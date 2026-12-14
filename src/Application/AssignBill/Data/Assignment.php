<?php

declare(strict_types=1);

namespace App\Application\AssignBill\Data;

/** A bill given its property by hand. */
final readonly class Assignment
{
    public function __construct(public string $billId, public string $propertyId)
    {
    }
}
