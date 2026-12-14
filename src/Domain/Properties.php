<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use RuntimeException;

/** Where properties and the place-of-use identifiers learned for them are kept. It can be down: that throws. */
interface Properties
{
    /** @throws RuntimeException */
    public function get(string $id): ?Property;

    /**
     * Every property, archived ones too, by name.
     *
     * @return list<Property>
     * @throws RuntimeException
     */
    public function all(): array;

    /**
     * Keeps a new property, or a changed one. A name another property has is refused by the store
     * (case ignored): that throws.
     *
     * @throws RuntimeException
     */
    public function save(Property $property): void;

    /**
     * Every identifier learned, of every property.
     *
     * @return list<KnownIdentifier>
     * @throws RuntimeException
     */
    public function identifiers(): array;

    /**
     * Learns place-of-use identifiers for a property (from a bill matched by its address, or
     * assigned by hand); one it knows already is kept once.
     *
     * @param list<FoundNumber> $numbers
     * @throws RuntimeException
     */
    public function learn(string $propertyId, array $numbers, DateTimeImmutable $at): void;

    /**
     * Forgets an identifier for one property (learned by mistake); other properties keep theirs.
     *
     * @return bool whether the property knew it
     * @throws RuntimeException
     */
    public function forget(string $propertyId, string $value): bool;
}
