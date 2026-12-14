<?php

declare(strict_types=1);

namespace App\Application\ReparseBills;

use App\Application\ReparseBills\Component\ReadAgain;
use App\Application\ReparseBills\Data\Reparse;
use App\Application\ReparseBills\Data\Reparsed;
use App\Domain\NotAllowed;
use App\Domain\NotFound;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: bills read again with the current parsers. */
final readonly class ReparseBills
{
    /** @return Pipeline<Reparse, Reparsed, NotFound|NotAllowed|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(Reparse::class, 'Reparse bills')
            ->pipe(ReadAgain::class);
    }
}
