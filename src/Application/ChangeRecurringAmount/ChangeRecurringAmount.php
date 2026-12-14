<?php

declare(strict_types=1);

namespace App\Application\ChangeRecurringAmount;

use App\Application\ChangeRecurringAmount\Component\ChangeAmount;
use App\Application\ChangeRecurringAmount\Data\AmountChange;
use App\Application\Shared\RecurringView;
use App\Domain\InvalidInput;
use App\Domain\NotFound;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: a recurring bill's amount changed from a month on. */
final readonly class ChangeRecurringAmount
{
    /** @return Pipeline<AmountChange, RecurringView, NotFound|InvalidInput|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(AmountChange::class, 'Change recurring amount')
            ->pipe(ChangeAmount::class);
    }
}
