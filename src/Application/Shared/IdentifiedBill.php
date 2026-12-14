<?php

declare(strict_types=1);

namespace App\Application\Shared;

use App\Domain\Bill;
use App\Domain\PropertyMatch;

/** A bill as its text identifies it, and the property that matched (or why none did). */
final readonly class IdentifiedBill
{
    public function __construct(public Bill $bill, public PropertyMatch $match)
    {
    }
}
