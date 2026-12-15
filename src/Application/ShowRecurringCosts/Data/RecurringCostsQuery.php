<?php

declare(strict_types=1);

namespace App\Application\ShowRecurringCosts\Data;

/** The month (`YYYY-MM`) to see the running fixed charges of, as given; none: the current one. */
final readonly class RecurringCostsQuery
{
    public function __construct(public ?string $month = null)
    {
    }
}
