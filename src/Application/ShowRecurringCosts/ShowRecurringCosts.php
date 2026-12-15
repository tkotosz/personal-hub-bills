<?php

declare(strict_types=1);

namespace App\Application\ShowRecurringCosts;

use App\Application\ShowRecurringCosts\Component\ReadRecurringCosts;
use App\Application\ShowRecurringCosts\Data\RecurringCostsQuery;
use App\Application\ShowRecurringCosts\Data\RecurringCostsView;
use App\Domain\InvalidInput;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: the fixed charges running in a month, and what they come to per month. */
final readonly class ShowRecurringCosts
{
    /** @return Pipeline<RecurringCostsQuery, RecurringCostsView, InvalidInput|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(RecurringCostsQuery::class, 'Show recurring costs')
            ->pipe(ReadRecurringCosts::class);
    }
}
