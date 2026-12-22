<?php

declare(strict_types=1);

namespace App\Application\MarkStatementSent;

use App\Application\MarkStatementSent\Component\MarkSent;
use App\Application\MarkStatementSent\Data\Sending;
use App\Application\MarkStatementSent\Data\Sent;
use App\Domain\NotAllowed;
use App\Domain\NotFound;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: a statement marked sent with the total the owner approved, its documents shared when asked. */
final readonly class MarkStatementSent
{
    /** @return Pipeline<Sending, Sent, NotFound|NotAllowed|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(Sending::class, 'Mark statement sent')
            ->pipe(MarkSent::class);
    }
}
