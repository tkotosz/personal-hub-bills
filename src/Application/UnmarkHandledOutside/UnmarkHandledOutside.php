<?php

declare(strict_types=1);

namespace App\Application\UnmarkHandledOutside;

use App\Application\Shared\ById;
use App\Application\UnmarkHandledOutside\Component\UnmarkIt;
use App\Application\Views\BillView;
use App\Domain\NotFound;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: a bill's handled-outside mark taken off. */
final readonly class UnmarkHandledOutside
{
    /** @return Pipeline<ById, BillView, NotFound|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ById::class, 'Unmark handled outside')
            ->pipe(UnmarkIt::class);
    }
}
