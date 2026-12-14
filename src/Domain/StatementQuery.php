<?php

declare(strict_types=1);

namespace App\Domain;

/** Which statements to list: of a property, in a status. */
final readonly class StatementQuery
{
    public function __construct(public ?string $propertyId = null, public ?StatementStatus $status = null)
    {
    }
}
