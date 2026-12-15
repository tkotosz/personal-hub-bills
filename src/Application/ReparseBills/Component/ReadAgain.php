<?php

declare(strict_types=1);

namespace App\Application\ReparseBills\Component;

use App\Application\ReparseBills\Data\Reparse;
use App\Application\ReparseBills\Data\Reparsed;
use App\Application\Shared\Announce;
use App\Application\Shared\ReadBill;
use App\Application\Shared\ReadDocument;
use App\Application\Views\Views;
use App\Domain\Bill;
use App\Domain\BillFields;
use App\Domain\BillFiles;
use App\Domain\BillQuery;
use App\Domain\Bills;
use App\Domain\BillState;
use App\Domain\MatchedBy;
use App\Domain\NotAllowed;
use App\Domain\NotFound;
use App\Domain\Properties;
use App\Domain\Statements;
use App\Domain\StatementStatus;
use App\Domain\Transaction;
use Psr\Clock\ClockInterface;

/**
 * Bills read again with the current parsers (a new parser, a fixed one): one bill, or every
 * `UNREADABLE` and `UNASSIGNED` one. Fields corrected by hand are kept. An unassigned bill is
 * matched again too, and moved to its place's folder (a property's, or the owner's own) when it
 * now has one. Bills without a
 * document (manual, recurring) have nothing to read.
 */
final readonly class ReadAgain
{
    public function __construct(
        private Bills $bills,
        private Statements $statements,
        private Properties $properties,
        private BillFiles $files,
        private ReadDocument $document,
        private ReadBill $reader,
        private Announce $announce,
        private Transaction $transaction,
        private ClockInterface $clock,
        private Views $views,
    ) {
    }

    public function __invoke(Reparse $reparse): Reparsed|NotFound|NotAllowed
    {
        if ($reparse->billId !== null) {
            $bill = $this->bills->get($reparse->billId);
            if ($bill === null) {
                return NotFound::bill($reparse->billId);
            }
            if ($bill->document === null) {
                return new NotAllowed('NO_DOCUMENT', 'The bill has no document to read');
            }
            $statement = $this->statements->holding([$bill->id])[$bill->id] ?? null;
            if ($statement !== null && $statement->status !== StatementStatus::Draft) {
                return new NotAllowed(
                    'BILL_IN_SENT_STATEMENT',
                    "The bill was charged in the statement of {$statement->month->asString()}, sent already",
                );
            }
            $bills = [$bill];
        } else {
            $bills = array_values(array_filter(
                [
                    ...$this->bills->find(new BillQuery(state: BillState::Unreadable), PHP_INT_MAX, 0)->bills,
                    ...$this->bills->find(new BillQuery(state: BillState::Unassigned), PHP_INT_MAX, 0)->bills,
                ],
                static fn (Bill $b): bool => $b->document !== null,
            ));
        }

        return new Reparsed($this->views->bills(array_map($this->again(...), $bills)));
    }

    private function again(Bill $bill): Bill
    {
        $document = $bill->document;
        if ($document === null) {
            return $bill;
        }
        $now = $this->clock->now();
        $text = $this->document->text($document->fileId);
        if ($text === null) {
            $gone = $bill->read(new BillFields(), ReadDocument::GONE, null, $now);
            $this->bills->save($gone);

            return $gone;
        }
        $matched = null;
        if (!$bill->isPlaced()) {
            $identified = $this->reader->identify($bill, $text);
            $matched = $identified->match;
            $bill = $identified->bill;
            if ($matched->propertyId !== null) {
                $bill = $bill->assignedTo($matched->propertyId, $now);
            } elseif ($matched->personal) {
                $bill = $bill->keptPersonal($now);
            }
        }
        $read = $bill->isPlaced() ? $this->reader->read($bill, $text) : $bill;
        $this->transaction->run(function () use ($read, $matched, $now): void {
            $this->bills->save($read);
            if ($matched?->by === MatchedBy::Address && $read->propertyId !== null) {
                $this->properties->learn($read->propertyId, $read->placeNumbers(), $now);
            }
            if ($matched?->found() === true) {
                $this->announce->bill($read, 'assigned');
            } else {
                $this->announce->document($read);
            }
        });
        if ($matched?->found() !== true) {
            return $read;
        }
        $file = $this->files->find($document->fileId);
        if ($file === null) {
            return $read;
        }
        $moved = $this->files->moveTo($file, $read->folder());
        $filed = $read->withDocument($document->movedTo($moved->path), $now);
        $this->bills->save($filed);

        return $filed;
    }
}
