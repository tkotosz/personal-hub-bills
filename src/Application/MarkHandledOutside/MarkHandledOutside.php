<?php

declare(strict_types=1);

namespace App\Application\MarkHandledOutside;

use App\Application\MarkHandledOutside\Component\MarkThem;
use App\Application\MarkHandledOutside\Data\HandledOutsideMarking;
use App\Application\MarkHandledOutside\Data\Marked;
use App\Domain\InvalidInput;
use App\Domain\NotAllowed;
use App\Domain\NotFound;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: bills marked as passed on outside the hub, so no statement takes them again. */
final readonly class MarkHandledOutside
{
    /** @return Pipeline<HandledOutsideMarking, Marked, NotFound|NotAllowed|InvalidInput|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(HandledOutsideMarking::class, 'Mark handled outside')
            ->pipe(MarkThem::class);
    }
}
