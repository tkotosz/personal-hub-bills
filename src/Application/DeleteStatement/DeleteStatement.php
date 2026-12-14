<?php

declare(strict_types=1);

namespace App\Application\DeleteStatement;

use App\Application\DeleteStatement\Component\DeleteDraft;
use App\Application\Shared\ById;
use App\Application\Views\StatementView;
use App\Domain\NotAllowed;
use App\Domain\NotFound;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: a draft statement deleted (the statement as it was is the answer). */
final readonly class DeleteStatement
{
    /** @return Pipeline<ById, StatementView, NotFound|NotAllowed|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ById::class, 'Delete statement')
            ->pipe(DeleteDraft::class);
    }
}
