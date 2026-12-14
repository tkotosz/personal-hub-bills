<?php

declare(strict_types=1);

namespace App\Domain;

/** A place-of-use identifier learned for a property from one of its bills. */
final readonly class KnownIdentifier
{
    public function __construct(public string $value, public NumberKind $kind, public string $propertyId)
    {
    }
}
