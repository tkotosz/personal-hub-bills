<?php

declare(strict_types=1);

namespace App\Application\UpdateStatement;

use App\Application\UpdateStatement\Component\ChangeDraft;
use App\Application\UpdateStatement\Data\StatementChange;
use App\Application\Views\StatementView;
use App\Domain\InvalidInput;
use App\Domain\NotAllowed;
use App\Domain\NotFound;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: a draft statement changed. */
final readonly class UpdateStatement
{
    /** @return Pipeline<StatementChange, StatementView, NotFound|InvalidInput|NotAllowed|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(StatementChange::class, 'Update statement')
            ->pipe(ChangeDraft::class);
    }
}
