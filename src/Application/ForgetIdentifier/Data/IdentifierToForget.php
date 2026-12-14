<?php

declare(strict_types=1);

namespace App\Application\ForgetIdentifier\Data;

/** A place-of-use identifier a property learned by mistake, as given. */
final readonly class IdentifierToForget
{
    public function __construct(public string $propertyId, public string $value)
    {
    }
}
