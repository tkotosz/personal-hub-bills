<?php

declare(strict_types=1);

namespace App\Application\EndRecurringBill;

use App\Application\EndRecurringBill\Component\EndIt;
use App\Application\EndRecurringBill\Data\RecurringEnd;
use App\Application\Shared\RecurringView;
use App\Domain\InvalidInput;
use App\Domain\NotFound;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: a recurring bill ended with a month. */
final readonly class EndRecurringBill
{
    /** @return Pipeline<RecurringEnd, RecurringView, NotFound|InvalidInput|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(RecurringEnd::class, 'End recurring bill')
            ->pipe(EndIt::class);
    }
}
