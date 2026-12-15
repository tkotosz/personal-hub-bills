<?php

declare(strict_types=1);

namespace App\Domain;

/** A customer, contract or payer number learned from a bill kept as the owner's own (not a property's). */
final readonly class PersonalIdentifier
{
    public function __construct(public string $value, public NumberKind $kind)
    {
    }
}
