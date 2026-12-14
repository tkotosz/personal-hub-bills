<?php

declare(strict_types=1);

namespace App\Application\ListStatements\Component;

use App\Application\ListStatements\Data\StatementsQuery;
use App\Application\Shared\Input;
use App\Application\Views\StatementList;
use App\Application\Views\Views;
use App\Domain\InvalidInput;
use App\Domain\StatementQuery;
use App\Domain\Statements;

/** The statements asked for, the latest month first. */
final readonly class ReadStatements
{
    public function __construct(private Statements $statements, private Views $views)
    {
    }

    public function __invoke(StatementsQuery $query): StatementList|InvalidInput
    {
        $status = $query->status === null ? null : Input::status($query->status, ['filter', 'status']);
        if ($status instanceof InvalidInput) {
            return $status;
        }
        $page = $this->statements->find(new StatementQuery($query->propertyId, $status), $query->first, $query->offset);

        return new StatementList(
            array_map($this->views->statement(...), $page->statements),
            $page->hasNextPage,
            $page->totalCount,
        );
    }
}
