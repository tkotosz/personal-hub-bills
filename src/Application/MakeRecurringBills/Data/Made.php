<?php

declare(strict_types=1);

namespace App\Application\MakeRecurringBills\Data;

/** How many bills a run made. */
final readonly class Made
{
    public function __construct(public int $count)
    {
    }
}
