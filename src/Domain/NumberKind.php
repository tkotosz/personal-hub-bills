<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * What a number printed on a bill is. Only the place-of-use ones (the place-of-use ID, a meter or
 * POD number) say which property a bill is for: an account, a customer or a payer can be shared by
 * several properties.
 */
enum NumberKind: string
{
    case PlaceOfUse = 'PLACE_OF_USE';
    case Meter = 'METER';
    case ContractAccount = 'CONTRACT_ACCOUNT';
    case Customer = 'CUSTOMER';
    case Payer = 'PAYER';

    public function identifiesPlace(): bool
    {
        return $this === self::PlaceOfUse || $this === self::Meter;
    }
}
