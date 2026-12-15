<?php

declare(strict_types=1);

namespace App\Application\ShowRecurringCosts\Data;

use App\Domain\RecurringCosts;

/** The fixed charges running in a month, with the names of their properties. */
final readonly class RecurringCostsView
{
    /** @param array<string, string> $propertyNames by property id */
    public function __construct(public RecurringCosts $costs, public array $propertyNames)
    {
    }
}
