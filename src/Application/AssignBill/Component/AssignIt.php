<?php

declare(strict_types=1);

namespace App\Application\AssignBill\Component;

use App\Application\AssignBill\Data\Assignment;
use App\Application\Shared\Announce;
use App\Application\Shared\ReadBill;
use App\Application\Shared\ReadDocument;
use App\Application\Views\BillView;
use App\Application\Views\Views;
use App\Domain\Bill;
use App\Domain\BillFields;
use App\Domain\BillFiles;
use App\Domain\Bills;
use App\Domain\BillState;
use App\Domain\NotAllowed;
use App\Domain\NotFound;
use App\Domain\PersonalIdentifiers;
use App\Domain\Properties;
use App\Domain\Property;
use App\Domain\Statements;
use App\Domain\Transaction;
use Psr\Clock\ClockInterface;

/**
 * The bill given its property (bills-plan.md, section 4, step 5): the property learns the bill's
 * place-of-use identifiers, so its later bills follow; the document moves to the property's
 * folder; a bill not read yet is read now. A bill in an active statement of another property is
 * refused: that statement is voided or changed first.
 *
 * Or, no property given, kept as the owner's own (a phone bill, a premium): the owner's side learns
 * its customer, contract and payer numbers, so their later bills with no place of use follow; the
 * document moves to `bills/personal/`. A bill in an active statement is refused: personal bills are
 * never charged on.
 */
final readonly class AssignIt
{
    public function __construct(
        private Bills $bills,
        private Properties $properties,
        private PersonalIdentifiers $personal,
        private Statements $statements,
        private BillFiles $files,
        private ReadDocument $document,
        private ReadBill $reader,
        private Announce $announce,
        private Transaction $transaction,
        private ClockInterface $clock,
        private Views $views,
    ) {
    }

    public function __invoke(Assignment $assignment): BillView|NotFound|NotAllowed
    {
        $bill = $this->bills->get($assignment->billId);
        if ($bill === null) {
            return NotFound::bill($assignment->billId);
        }
        $property = null;
        if ($assignment->propertyId !== null) {
            $property = $this->properties->get($assignment->propertyId);
            if ($property === null) {
                return NotFound::property($assignment->propertyId);
            }
        }
        $statement = $this->statements->holding([$bill->id])[$bill->id] ?? null;
        if ($statement !== null && $bill->propertyId !== $property?->id) {
            return new NotAllowed(
                'BILL_IN_STATEMENT',
                "The bill is in the statement of {$statement->month->asString()}"
                    . ($property === null ? ': a personal bill is never charged on' : ' of another property'),
            );
        }
        $now = $this->clock->now();
        $assigned = $property === null ? $bill->keptPersonal($now) : $bill->assignedTo($property->id, $now);
        $text = $bill->state !== BillState::Parsed && $bill->document !== null
            ? $this->document->text($bill->document->fileId)
            : null;
        if ($text !== null) {
            $assigned = $this->reader->read($assigned, $text);
        } elseif ($bill->state !== BillState::Parsed && $bill->document !== null) {
            $assigned = $assigned->read(new BillFields(), ReadDocument::GONE, null, $now);
        } elseif ($bill->state !== BillState::Parsed) {
            $assigned = $assigned->corrected($assigned->fields, [], $now);
        }
        $changed = self::moved($bill, $property);
        $this->transaction->run(function () use ($assigned, $changed, $now): void {
            $this->bills->save($assigned);
            if ($changed && $assigned->propertyId !== null) {
                $this->properties->learn($assigned->propertyId, $assigned->placeNumbers(), $now);
            }
            if ($changed && $assigned->personal) {
                $this->personal->learn($assigned->ownerNumbers(), $now);
            }
            $this->announce->bill($assigned, $changed ? 'assigned' : null);
        });

        return $this->views->bill($this->filed($assigned));
    }

    /** Whether the bill gets another place: another property, or kept personal now. */
    private static function moved(Bill $bill, ?Property $property): bool
    {
        return $property === null ? !$bill->personal : $bill->propertyId !== $property->id;
    }

    /** The document moved to its place's folder, when it is not there yet. */
    private function filed(Bill $bill): Bill
    {
        $file = $bill->document === null ? null : $this->files->find($bill->document->fileId);
        if ($file === null || str_starts_with($file->path, $bill->folder() . '/')) {
            return $bill;
        }
        $moved = $this->files->moveTo($file, $bill->folder());
        $filed = $bill->withDocument($bill->document->movedTo($moved->path), $this->clock->now());
        $this->bills->save($filed);

        return $filed;
    }
}
