<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\KnownIdentifier;
use App\Domain\Properties;
use App\Domain\Property;
use DateTimeImmutable;
use RuntimeException;

/** The properties in memory: for the application tests. A name taken is refused, as the database refuses it. */
final readonly class InMemoryProperties implements Properties
{
    public function __construct(private InMemoryData $data)
    {
    }

    public function get(string $id): ?Property
    {
        return $this->data->properties[$id] ?? null;
    }

    public function all(): array
    {
        $all = array_values($this->data->properties);
        usort($all, static fn (Property $a, Property $b): int => strcmp($a->name->asString(), $b->name->asString()));

        return $all;
    }

    public function save(Property $property): void
    {
        foreach ($this->data->properties as $other) {
            if ($other->id !== $property->id && $other->name->equals($property->name)) {
                throw new RuntimeException('A property has that name already');
            }
        }
        $this->data->properties[$property->id] = $property;
    }

    public function identifiers(): array
    {
        return $this->data->identifiers;
    }

    public function forget(string $propertyId, string $value): bool
    {
        $kept = array_values(array_filter(
            $this->data->identifiers,
            static fn (KnownIdentifier $k): bool => $k->propertyId !== $propertyId || $k->value !== $value,
        ));
        $forgotten = count($kept) < count($this->data->identifiers);
        $this->data->identifiers = $kept;

        return $forgotten;
    }

    public function learn(string $propertyId, array $numbers, DateTimeImmutable $at): void
    {
        foreach ($numbers as $number) {
            $known = new KnownIdentifier($number->value, $number->kind, $propertyId);
            foreach ($this->data->identifiers as $had) {
                if ($had->value === $known->value && $had->propertyId === $propertyId) {
                    continue 2;
                }
            }
            $this->data->identifiers[] = $known;
        }
    }
}
