<?php

declare(strict_types=1);

namespace App\Domain;

/** One group of costs: its key (`2026-11`, `PHONE`, a property's id or `personal`, a provider), a label, its totals. */
final readonly class CostGroup
{
    /** @param list<CostAmount> $totals */
    public function __construct(public string $key, public string $label, public array $totals)
    {
    }
}
