<?php

declare(strict_types=1);

namespace App\Application\Views;

use App\Domain\PersonalIdentifier;

/** The numbers learned from the owner's own bills (customer, contract, payer), by value. */
final readonly class PersonalIdentifierList
{
    /** @param list<PersonalIdentifier> $identifiers */
    public function __construct(public array $identifiers)
    {
    }
}
