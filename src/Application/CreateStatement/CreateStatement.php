<?php

declare(strict_types=1);

namespace App\Application\CreateStatement;

use App\Application\CreateStatement\Component\DraftIt;
use App\Application\CreateStatement\Data\NewStatement;
use App\Application\Views\StatementView;
use App\Domain\InvalidInput;
use App\Domain\NotAllowed;
use App\Domain\NotFound;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: a draft statement of a property's month. */
final readonly class CreateStatement
{
    /** @return Pipeline<NewStatement, StatementView, NotFound|InvalidInput|NotAllowed|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(NewStatement::class, 'Create statement')
            ->pipe(DraftIt::class);
    }
}
