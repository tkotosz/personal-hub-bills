<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * Finds the property a bill is for, only by what identifies its place of use: never by the
 * billing address, never by an account, customer or payer number (several properties can share
 * one).
 *
 * 1. A place-of-use identifier (place-of-use ID, meter or POD number) known for exactly one
 *    property. One known for two properties is ambiguous and not used.
 * 2. Else the place-of-use address, compared loosely with the properties' addresses.
 *
 * Archived properties get no bills by matching.
 */
final readonly class PropertyMatcher
{
    /**
     * @param list<FoundNumber> $numbers the numbers found on the bill
     * @param list<Property> $properties every property, archived ones too
     * @param list<KnownIdentifier> $known every identifier learned so far
     */
    public function match(array $numbers, ?string $placeAddress, array $properties, array $known): PropertyMatch
    {
        $active = [];
        foreach ($properties as $property) {
            if (!$property->isArchived()) {
                $active[$property->id] = $property;
            }
        }
        $found = [];
        foreach ($numbers as $number) {
            if (!$number->kind->identifiesPlace()) {
                continue;
            }
            $owners = array_values(array_unique(array_map(
                static fn (KnownIdentifier $k): string => $k->propertyId,
                array_filter($known, static fn (KnownIdentifier $k): bool => $k->value === $number->value),
            )));
            if (count($owners) === 1 && isset($active[$owners[0]])) {
                $found[$owners[0]] = true;
            }
        }
        if (count($found) === 1) {
            return PropertyMatch::by(array_key_first($found), MatchedBy::Identifier);
        }
        if (count($found) > 1) {
            return PropertyMatch::none('Its place-of-use identifiers belong to different properties');
        }
        if ($placeAddress === null || trim($placeAddress) === '') {
            return PropertyMatch::none('No known place-of-use identifier and no place-of-use address on it');
        }
        $fitting = array_values(array_filter(
            $active,
            static fn (Property $p): bool => $p->address->matches($placeAddress),
        ));

        return match (count($fitting)) {
            1 => PropertyMatch::by($fitting[0]->id, MatchedBy::Address),
            0 => PropertyMatch::none("No property has its place-of-use address ($placeAddress)"),
            default => PropertyMatch::none("Its place-of-use address fits several properties ($placeAddress)"),
        };
    }

    /**
     * The identifiers that are ambiguous: known for more than one property.
     *
     * @param list<KnownIdentifier> $known
     * @return list<string>
     */
    public static function ambiguous(array $known): array
    {
        $owners = [];
        foreach ($known as $k) {
            $owners[$k->value][$k->propertyId] = true;
        }

        return array_map(
            strval(...),
            array_keys(array_filter($owners, static fn (array $o): bool => count($o) > 1)),
        );
    }
}
