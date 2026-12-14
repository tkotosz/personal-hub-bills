<?php

declare(strict_types=1);

namespace App\Application\VoidStatement;

use App\Application\Shared\ById;
use App\Application\Views\StatementView;
use App\Application\VoidStatement\Component\VoidIt;
use App\Domain\NotAllowed;
use App\Domain\NotFound;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: a sent statement voided. */
final readonly class VoidStatement
{
    /** @return Pipeline<ById, StatementView, NotFound|NotAllowed|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ById::class, 'Void statement')
            ->pipe(VoidIt::class);
    }
}
