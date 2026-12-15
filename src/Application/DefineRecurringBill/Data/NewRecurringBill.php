<?php

declare(strict_types=1);

namespace App\Application\DefineRecurringBill\Data;

/** A fixed charge on schedule, of a property or (no property) the owner's own, as given. */
final readonly class NewRecurringBill
{
    public function __construct(
        public ?string $propertyId,
        public string $label,
        public string $type,
        public int $amount,
        public string $firstMonth,
        public ?string $lastMonth,
        public string $currency = 'HUF',
        public string $frequency = 'MONTHLY',
    ) {
    }
}
