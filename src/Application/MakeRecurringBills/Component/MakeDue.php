<?php

declare(strict_types=1);

namespace App\Application\MakeRecurringBills\Component;

use App\Application\MakeRecurringBills\Data\Made;
use App\Application\MakeRecurringBills\Data\MakeRound;
use App\Application\Shared\MakeMonths;
use App\Domain\RecurringBills;

/** Every recurring bill's months made up to the current one. */
final readonly class MakeDue
{
    public function __construct(private RecurringBills $recurring, private MakeMonths $months)
    {
    }

    public function __invoke(MakeRound $round): Made
    {
        $count = 0;
        foreach ($this->recurring->all() as $recurring) {
            $count += count($this->months->make($recurring));
        }

        return new Made($count);
    }
}
