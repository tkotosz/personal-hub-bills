<?php

declare(strict_types=1);

namespace App\Application\ListBills;

use App\Application\ListBills\Component\ReadBills;
use App\Application\ListBills\Data\BillsQuery;
use App\Application\Views\BillList;
use App\Domain\InvalidInput;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: bills, by property, state, type, provider, usage period, statement. */
final readonly class ListBills
{
    /** @return Pipeline<BillsQuery, BillList, InvalidInput|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(BillsQuery::class, 'List bills')
            ->pipe(ReadBills::class);
    }
}
