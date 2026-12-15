<?php

declare(strict_types=1);

namespace App\Application\ShowCosts\Data;

/** Which costs to add up, as given: a span of months (`YYYY-MM`, both included) and the grouping. */
final readonly class CostsQuery
{
    public function __construct(public string $from, public string $to, public string $groupBy = 'MONTH')
    {
    }
}
