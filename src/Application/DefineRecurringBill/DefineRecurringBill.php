<?php

declare(strict_types=1);

namespace App\Application\DefineRecurringBill;

use App\Application\DefineRecurringBill\Component\DefineIt;
use App\Application\DefineRecurringBill\Data\NewRecurringBill;
use App\Application\Shared\RecurringView;
use App\Domain\InvalidInput;
use App\Domain\NotFound;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: a fixed charge on schedule defined, of a property or the owner's own. */
final readonly class DefineRecurringBill
{
    /** @return Pipeline<NewRecurringBill, RecurringView, NotFound|InvalidInput|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(NewRecurringBill::class, 'Define recurring bill')
            ->pipe(DefineIt::class);
    }
}
