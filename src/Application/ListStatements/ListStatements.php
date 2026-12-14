<?php

declare(strict_types=1);

namespace App\Application\ListStatements;

use App\Application\ListStatements\Component\ReadStatements;
use App\Application\ListStatements\Data\StatementsQuery;
use App\Application\Views\StatementList;
use App\Domain\InvalidInput;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: statements, by property and status. */
final readonly class ListStatements
{
    /** @return Pipeline<StatementsQuery, StatementList, InvalidInput|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(StatementsQuery::class, 'List statements')
            ->pipe(ReadStatements::class);
    }
}
