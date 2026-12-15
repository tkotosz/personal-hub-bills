<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * What the bills of a span of months add up to, grouped (bills-own-costs-plan.md, section 7). A
 * bill counts in the month its usage period starts (a yearly premium in its first month), with its
 * total (or, when it has none, its amount to pay), in its own currency. Rent is no cost (it is
 * what a tenant owes the owner) and is left out. Only `PARSED` bills count:
 * the others starting in the span are counted apart (`notCounted`), to be corrected; the bills
 * waiting for their place (`unassigned`, anywhere: their months are not read yet) too.
 */
final readonly class Costs
{
    public const string PERSONAL = 'personal';

    /**
     * @param list<CostGroup> $groups by key
     * @param list<CostAmount> $totals
     */
    private function __construct(
        public Month $from,
        public Month $to,
        public CostGrouping $groupBy,
        public array $groups,
        public array $totals,
        public int $notCounted,
        public int $unassigned,
    ) {
    }

    /**
     * @param list<Bill> $bills bills whose usage period may start in the span (others are left out)
     * @param array<string, string> $propertyNames by property id
     * @param int $unassigned the bills waiting for their place
     */
    public static function of(
        array $bills,
        Month $from,
        Month $to,
        CostGrouping $groupBy,
        array $propertyNames,
        int $unassigned = 0,
    ): self {
        $sums = [];
        $labels = [];
        $totals = [];
        $notCounted = 0;
        foreach ($bills as $bill) {
            $start = $bill->fields->period?->from->month();
            if ($start === null || $start->isBefore($from) || $to->isBefore($start)) {
                continue;
            }
            if ($bill->fields->type?->isCost() === false) {
                continue;
            }
            $amount = $bill->fields->total ?? $bill->fields->amountToPay;
            if ($bill->state !== BillState::Parsed || $amount === null) {
                $notCounted++;
                continue;
            }
            [$key, $label] = self::group($bill, $start, $groupBy, $propertyNames);
            $currency = $bill->fields->currency;
            $sums[$key][$currency] = ($sums[$key][$currency] ?? 0) + $amount;
            $labels[$key] = $label;
            $totals[$currency] = ($totals[$currency] ?? 0) + $amount;
        }
        ksort($sums, SORT_STRING);
        $groups = [];
        foreach ($sums as $key => $byCurrency) {
            $groups[] = new CostGroup($key, $labels[$key] ?? $key, CostAmount::list($byCurrency));
        }

        return new self($from, $to, $groupBy, $groups, CostAmount::list($totals), $notCounted, $unassigned);
    }

    /**
     * @param array<string, string> $propertyNames
     * @return array{string, string} the key and the label of a bill's group
     */
    private static function group(Bill $bill, Month $start, CostGrouping $groupBy, array $propertyNames): array
    {
        return match ($groupBy) {
            CostGrouping::Month => [$start->asString(), $start->asString()],
            CostGrouping::Type => [
                $bill->fields->type->value ?? BillType::Other->value,
                $bill->fields->type?->words() ?? BillType::Other->words(),
            ],
            CostGrouping::Property => $bill->propertyId === null
                ? [self::PERSONAL, 'Personal']
                : [$bill->propertyId, $propertyNames[$bill->propertyId] ?? $bill->propertyId],
            CostGrouping::Provider => [
                mb_strtolower($bill->fields->provider ?? $bill->label ?? 'unknown'),
                $bill->fields->provider ?? $bill->label ?? 'Unknown',
            ],
        };
    }
}
