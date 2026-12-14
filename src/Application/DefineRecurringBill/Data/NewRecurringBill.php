<?php

declare(strict_types=1);

namespace App\Application\DefineRecurringBill\Data;

/** A fixed monthly charge of a property, as given. */
final readonly class NewRecurringBill
{
    public function __construct(
        public string $propertyId,
        public string $label,
        public string $type,
        public int $amount,
        public string $firstMonth,
        public ?string $lastMonth,
        public string $currency = 'HUF',
    ) {
    }
}
