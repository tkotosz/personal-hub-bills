<?php

declare(strict_types=1);

namespace App\Application\MarkHandledOutside\Component;

use App\Application\MarkHandledOutside\Data\HandledOutsideMarking;
use App\Application\MarkHandledOutside\Data\Marked;
use App\Application\Views\Views;
use App\Domain\Bills;
use App\Domain\HandledOutside;
use App\Domain\InvalidInput;
use App\Domain\NotAllowed;
use App\Domain\NotFound;
use App\Domain\Statements;
use App\Domain\Transaction;
use Psr\Clock\ClockInterface;

/**
 * The bills marked as passed on outside the hub (the archive from before it kept statements), all
 * of them or none: an id with no bill, or a bill in an active statement (passed on in the hub
 * already), refuses the whole marking. A bill marked already keeps its first note.
 */
final readonly class MarkThem
{
    public function __construct(
        private Bills $bills,
        private Statements $statements,
        private Transaction $transaction,
        private ClockInterface $clock,
        private Views $views,
    ) {
    }

    public function __invoke(HandledOutsideMarking $marking): Marked|NotFound|NotAllowed|InvalidInput
    {
        $handled = HandledOutside::from($marking->note, $this->clock->now());
        if ($handled instanceof InvalidInput) {
            return $handled;
        }
        $ids = array_values(array_unique($marking->billIds));
        if ($ids === []) {
            return new InvalidInput('NO_BILLS', ['input', 'billIds'], 'Give at least one bill.');
        }
        $bills = $this->bills->some($ids);
        foreach ($ids as $id) {
            if (!isset($bills[$id])) {
                return NotFound::bill($id);
            }
        }
        $holding = $this->statements->holding($ids);
        if ($holding !== []) {
            $billId = array_key_first($holding);

            return new NotAllowed(
                'BILL_IN_STATEMENT',
                "Bill $billId is in the statement of {$holding[$billId]->month->asString()}: passed on in the hub",
            );
        }
        $marked = $this->transaction->run(function () use ($bills, $handled): array {
            $marked = [];
            foreach ($bills as $bill) {
                if ($bill->handledOutside === null) {
                    $bill = $bill->handledOutside($handled);
                    $this->bills->save($bill);
                }
                $marked[] = $bill;
            }

            return $marked;
        });

        return new Marked($this->views->bills($marked));
    }
}
