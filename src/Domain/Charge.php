<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * Which amount of a bill a statement charges: the amount to pay (the default), or the bill's total
 * (for an account shared between properties, where a credit of one lowers another's next bill).
 */
enum Charge: string
{
    case AmountToPay = 'AMOUNT_TO_PAY';
    case Total = 'TOTAL';
}
