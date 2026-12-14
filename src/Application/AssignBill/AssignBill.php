<?php

declare(strict_types=1);

namespace App\Application\AssignBill;

use App\Application\AssignBill\Component\AssignIt;
use App\Application\AssignBill\Data\Assignment;
use App\Application\Views\BillView;
use App\Domain\NotAllowed;
use App\Domain\NotFound;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: a bill given its property by hand. */
final readonly class AssignBill
{
    /** @return Pipeline<Assignment, BillView, NotFound|NotAllowed|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(Assignment::class, 'Assign bill')
            ->pipe(AssignIt::class);
    }
}
