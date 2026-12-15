<?php

declare(strict_types=1);

namespace App\Domain;

/** The property a bill is for, or that it is the owner's own (`personal`), how it was found, or why neither was. */
final readonly class PropertyMatch
{
    private function __construct(
        public ?string $propertyId,
        public MatchedBy $by,
        public ?string $reason,
        public bool $personal = false,
    ) {
    }

    public static function by(string $propertyId, MatchedBy $by): self
    {
        return new self($propertyId, $by, null);
    }

    /** The owner's own: a customer, contract or payer number on it was learned from their own bills. */
    public static function personal(): self
    {
        return new self(null, MatchedBy::PersonalIdentifier, null, true);
    }

    public static function none(string $reason): self
    {
        return new self(null, MatchedBy::Nothing, $reason);
    }

    /** Whether a place was found: a property, or the owner's own. */
    public function found(): bool
    {
        return $this->propertyId !== null || $this->personal;
    }
}
