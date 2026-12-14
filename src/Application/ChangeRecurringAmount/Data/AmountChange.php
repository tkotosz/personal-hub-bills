<?php

declare(strict_types=1);

namespace App\Application\ChangeRecurringAmount\Data;

/** A recurring bill's new amount from a month on. */
final readonly class AmountChange
{
    public function __construct(public string $recurringId, public string $fromMonth, public int $amount)
    {
    }
}
