<?php

declare(strict_types=1);

namespace App\Domain;

/** A recurring bill's amount from a month on. */
final readonly class RecurringAmount
{
    public function __construct(public Month $from, public int $amount)
    {
    }
}
