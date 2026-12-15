<?php

declare(strict_types=1);

namespace App\Domain;

/** How often a recurring bill makes a bill: every month, every three months or once a year. */
enum Frequency: string
{
    case Monthly = 'MONTHLY';
    case Quarterly = 'QUARTERLY';
    case Yearly = 'YEARLY';

    /** @return positive-int the months one of its bills covers */
    public function months(): int
    {
        return match ($this) {
            self::Monthly => 1,
            self::Quarterly => 3,
            self::Yearly => 12,
        };
    }
}
