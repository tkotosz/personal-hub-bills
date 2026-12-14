<?php

declare(strict_types=1);

namespace App\Domain;

/** The property a bill is for, how it was found, or why none was. */
final readonly class PropertyMatch
{
    private function __construct(public ?string $propertyId, public MatchedBy $by, public ?string $reason)
    {
    }

    public static function by(string $propertyId, MatchedBy $by): self
    {
        return new self($propertyId, $by, null);
    }

    public static function none(string $reason): self
    {
        return new self(null, MatchedBy::Nothing, $reason);
    }
}
