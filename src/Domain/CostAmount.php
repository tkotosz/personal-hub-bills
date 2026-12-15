<?php

declare(strict_types=1);

namespace App\Domain;

/** An amount in one currency: costs are never converted, so a total has one per currency. */
final readonly class CostAmount
{
    public function __construct(public string $currency, public int $amount)
    {
    }

    /**
     * Amounts added up per currency, by currency.
     *
     * @param array<string, int> $byCurrency
     * @return list<self>
     */
    public static function list(array $byCurrency): array
    {
        ksort($byCurrency, SORT_STRING);
        $list = [];
        foreach ($byCurrency as $currency => $amount) {
            $list[] = new self($currency, $amount);
        }

        return $list;
    }
}
