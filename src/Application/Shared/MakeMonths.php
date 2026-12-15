<?php

declare(strict_types=1);

namespace App\Application\Shared;

use App\Domain\Bill;
use App\Domain\BillFields;
use App\Domain\BillOrigin;
use App\Domain\Bills;
use App\Domain\BillState;
use App\Domain\Day;
use App\Domain\Ids;
use App\Domain\Month;
use App\Domain\RecurringBill;
use App\Domain\RecurringBills;
use App\Domain\Transaction;
use DateTimeZone;
use Psr\Clock\ClockInterface;
use RuntimeException;

/**
 * A recurring bill's bills made, up to the current month (in the owner's time zone): each of its
 * months not made yet gets its bill (usage period the months its frequency covers, no document,
 * `PARSED`; the owner's own when it has no property), with that month's amount. A month missed
 * (the service was down) is caught up; a month is made once, even when its bill was deleted.
 */
final readonly class MakeMonths
{
    public function __construct(
        private RecurringBills $recurring,
        private Bills $bills,
        private Announce $announce,
        private Transaction $transaction,
        private Ids $ids,
        private ClockInterface $clock,
        private DateTimeZone $zone,
    ) {
    }

    public function currentMonth(): Month
    {
        return Day::ofMoment($this->clock->now(), $this->zone)->month();
    }

    /**
     * @return list<Bill> the bills made now
     * @throws RuntimeException
     */
    public function make(RecurringBill $recurring): array
    {
        $made = $this->recurring->madeMonths($recurring->id);
        $bills = [];
        foreach ($recurring->monthsUntil($this->currentMonth()) as $month) {
            if (in_array($month->asString(), $made, true)) {
                continue;
            }
            $now = $this->clock->now();
            $amount = $recurring->amountFor($month);
            $bill = new Bill(
                $this->ids->next(),
                BillOrigin::Recurring,
                BillState::Parsed,
                $recurring->propertyId,
                new BillFields(
                    type: $recurring->type,
                    period: $recurring->periodOf($month),
                    total: $amount,
                    amountToPay: $amount,
                    currency: $recurring->currency,
                ),
                [],
                null,
                null,
                null,
                null,
                $recurring->label,
                $recurring->id,
                $month,
                [],
                $now,
                $now,
                null,
                $recurring->isPersonal(),
            );
            $this->transaction->run(function () use ($bill, $recurring, $month): void {
                $this->recurring->made($recurring->id, $month);
                $this->bills->save($bill);
                $this->announce->bill($bill, 'added');
            });
            $bills[] = $bill;
        }

        return $bills;
    }
}
