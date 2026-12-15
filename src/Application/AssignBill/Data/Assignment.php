<?php

declare(strict_types=1);

namespace App\Application\AssignBill\Data;

/** A bill given its place by hand: a property, or (no property) kept as the owner's own. */
final readonly class Assignment
{
    public function __construct(public string $billId, public ?string $propertyId)
    {
    }
}
