<?php

declare(strict_types=1);

namespace App\Application\MarkStatementPaid;

use App\Application\MarkStatementPaid\Component\MarkPaid;
use App\Application\Shared\ById;
use App\Application\Views\StatementView;
use App\Domain\NotAllowed;
use App\Domain\NotFound;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: a statement marked paid. */
final readonly class MarkStatementPaid
{
    /** @return Pipeline<ById, StatementView, NotFound|NotAllowed|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ById::class, 'Mark statement paid')
            ->pipe(MarkPaid::class);
    }
}
