<?php

declare(strict_types=1);

namespace App\Application\ShowCosts;

use App\Application\ShowCosts\Component\AddUpCosts;
use App\Application\ShowCosts\Data\CostsQuery;
use App\Domain\Costs;
use App\Domain\InvalidInput;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: what the bills of a span of months add up to, grouped. */
final readonly class ShowCosts
{
    /** @return Pipeline<CostsQuery, Costs, InvalidInput|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(CostsQuery::class, 'Show costs')
            ->pipe(AddUpCosts::class);
    }
}
