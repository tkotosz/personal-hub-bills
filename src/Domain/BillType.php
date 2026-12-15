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

    /** Its word in a title: `electricity`, `common cost`. */
    public function words(): string
    {
        return strtolower(str_replace('_', ' ', $this->value));
    }
}
