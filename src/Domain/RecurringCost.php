<?php

declare(strict_types=1);

namespace App\Domain;

/** A recurring bill running in a month: its amount then, and that amount spread per month (a yearly one's twelfth, rounded). */
final readonly class RecurringCost
{
    public function __construct(public RecurringBill $recurring, public int $amount, public int $perMonth)
    {
    }
}
