<?php

declare(strict_types=1);

namespace App\Application\MakeRecurringBills;

use App\Application\MakeRecurringBills\Component\MakeDue;
use App\Application\MakeRecurringBills\Data\Made;
use App\Application\MakeRecurringBills\Data\MakeRound;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: the recurring bills' months made (from the first of a month), missed ones caught up. */
final readonly class MakeRecurringBills
{
    /** @return Pipeline<MakeRound, Made, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(MakeRound::class, 'Make recurring bills')
            ->pipe(MakeDue::class);
    }
}
