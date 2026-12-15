<?php

declare(strict_types=1);

namespace App\Domain;

/** What a bill is for. */
enum BillType: string
{
    case Electricity = 'ELECTRICITY';
    case Gas = 'GAS';
    case Water = 'WATER';
    case Heating = 'HEATING';
    case CommonCost = 'COMMON_COST';
    case Rent = 'RENT';
    case Mortgage = 'MORTGAGE';
    case Phone = 'PHONE';
    case Internet = 'INTERNET';
    case Insurance = 'INSURANCE';
    case Subscription = 'SUBSCRIPTION';
    case Other = 'OTHER';

    /** Whether the owner pays it: every type but rent, which here is what a tenant owes the owner. */
    public function isCost(): bool
    {
        return $this !== self::Rent;
    }

    /** Its word in a title: `electricity`, `common cost`. */
    public function words(): string
    {
        return strtolower(str_replace('_', ' ', $this->value));
    }
}
