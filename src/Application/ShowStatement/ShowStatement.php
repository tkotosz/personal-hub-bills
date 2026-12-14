<?php

declare(strict_types=1);

namespace App\Application\ShowStatement;

use App\Application\Shared\ById;
use App\Application\ShowStatement\Component\FindStatement;
use App\Application\Views\StatementView;
use App\Domain\NotFound;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: one statement with its bills and totals. */
final readonly class ShowStatement
{
    /** @return Pipeline<ById, StatementView, NotFound|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ById::class, 'Show statement')
            ->pipe(FindStatement::class);
    }
}
