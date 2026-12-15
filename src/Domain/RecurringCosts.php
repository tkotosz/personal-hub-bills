<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * The fixed charges running in a month (begun, not ended), of the properties and the owner's own,
 * and what they come to per month, per currency (bills-own-costs-plan.md, section 7). Rent is no
 * cost (it is what a tenant owes the owner) and is left out.
 */
final readonly class RecurringCosts
{
    /**
     * @param list<RecurringCost> $costs
     * @param list<CostAmount> $perMonth
     */
    private function __construct(public Month $month, public array $costs, public array $perMonth)
    {
    }

    /** @param list<RecurringBill> $recurring */
    public static function of(array $recurring, Month $month): self
    {
        $costs = [];
        $sums = [];
        foreach ($recurring as $bill) {
            if (!$bill->runsIn($month) || !$bill->type->isCost()) {
                continue;
            }
            $amount = $bill->amountFor($month);
            $perMonth = (int) round($amount / $bill->frequency->months());
            $costs[] = new RecurringCost($bill, $amount, $perMonth);
            $sums[$bill->currency] = ($sums[$bill->currency] ?? 0) + $perMonth;
        }

        return new self($month, $costs, CostAmount::list($sums));
    }
}
