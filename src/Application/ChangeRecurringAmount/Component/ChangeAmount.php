<?php

declare(strict_types=1);

namespace App\Application\ChangeRecurringAmount\Component;

use App\Application\ChangeRecurringAmount\Data\AmountChange;
use App\Application\Shared\Input;
use App\Application\Shared\RecurringView;
use App\Domain\InvalidInput;
use App\Domain\Month;
use App\Domain\NotFound;
use App\Domain\RecurringBills;

/**
 * The new amount set from a month on. Bills made already keep their amounts (a bill of that month
 * made already is corrected by hand, if it should change); the amounts over time are kept.
 */
final readonly class ChangeAmount
{
    public function __construct(private RecurringBills $recurring)
    {
    }

    public function __invoke(AmountChange $change): RecurringView|NotFound|InvalidInput
    {
        $recurring = $this->recurring->get($change->recurringId);
        if ($recurring === null) {
            return NotFound::recurring($change->recurringId);
        }
        $from = Input::month($change->fromMonth, ['fromMonth']);
        $amount = Input::amount($change->amount, ['amount']);
        if (!$from instanceof Month) {
            return $from;
        }
        if (!is_int($amount)) {
            return $amount;
        }
        if ($from->isBefore($recurring->firstMonth)) {
            return new InvalidInput(
                'INVALID_MONTH',
                ['fromMonth'],
                'The month is before the recurring bill\'s first one.',
            );
        }
        $changed = $recurring->withAmount($from, $amount);
        $this->recurring->save($changed);

        return new RecurringView($changed, []);
    }
}
