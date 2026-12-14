<?php

declare(strict_types=1);

namespace App\Application\EndRecurringBill\Component;

use App\Application\EndRecurringBill\Data\RecurringEnd;
use App\Application\Shared\Announce;
use App\Application\Shared\Input;
use App\Application\Shared\RecurringView;
use App\Domain\Bill;
use App\Domain\Bills;
use App\Domain\InvalidInput;
use App\Domain\Month;
use App\Domain\NotFound;
use App\Domain\RecurringBills;
use App\Domain\Statements;
use App\Domain\Transaction;

/**
 * The recurring bill ends with a month: no bill is made after it. Bills it made for later months
 * already (the rent of a month the tenant had moved out) are removed, unless a statement holds one.
 */
final readonly class EndIt
{
    public function __construct(
        private RecurringBills $recurring,
        private Bills $bills,
        private Statements $statements,
        private Announce $announce,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(RecurringEnd $end): RecurringView|NotFound|InvalidInput
    {
        $recurring = $this->recurring->get($end->recurringId);
        if ($recurring === null) {
            return NotFound::recurring($end->recurringId);
        }
        $last = Input::month($end->lastMonth, ['lastMonth']);
        if (!$last instanceof Month) {
            return $last;
        }
        if ($last->isBefore($recurring->firstMonth)) {
            return new InvalidInput('INVALID_MONTH', ['lastMonth'], 'The last month is before the first one.');
        }
        $ended = $recurring->endingWith($last);
        $later = array_values(array_filter(
            $this->bills->ofRecurring($recurring->id),
            static fn (Bill $b): bool => $b->recurringMonth !== null && $last->isBefore($b->recurringMonth),
        ));
        $held = $this->statements->holding(array_map(static fn (Bill $b): string => $b->id, $later));
        $removed = array_values(array_filter($later, static fn (Bill $b): bool => !isset($held[$b->id])));
        $this->transaction->run(function () use ($ended, $removed): void {
            $this->recurring->save($ended);
            foreach ($removed as $bill) {
                $this->bills->delete($bill->id);
                $this->announce->billDeleted($bill);
            }
        });

        return new RecurringView($ended, [], array_map(static fn (Bill $b): string => $b->id, $removed));
    }
}
