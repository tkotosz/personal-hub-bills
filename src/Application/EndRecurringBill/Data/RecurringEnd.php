<?php

declare(strict_types=1);

namespace App\Application\EndRecurringBill\Data;

/** A recurring bill's last month. */
final readonly class RecurringEnd
{
    public function __construct(public string $recurringId, public string $lastMonth)
    {
    }
}
