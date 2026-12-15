<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\Address;
use App\Domain\FoundNumber;
use App\Domain\KnownIdentifier;
use App\Domain\MatchedBy;
use App\Domain\NumberKind;
use App\Domain\PersonalIdentifier;
use App\Domain\Property;
use App\Domain\PropertyMatcher;
use App\Domain\PropertyName;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;

/** The matcher's edges: the cases the features leave to it. */
final class PropertyMatcherTest extends TestCase
{
    public function testIdentifiersOfTwoPropertiesOnOneBillMatchNeither(): void
    {
        $match = new PropertyMatcher()->match(
            [self::number(NumberKind::PlaceOfUse, 'P-1'), self::number(NumberKind::Meter, 'M-2')],
            '6720 Sampletown, Example utca 12. 2/5',
            [self::property('a', '2/5'), self::property('b', '3/1')],
            [
                new KnownIdentifier('P-1', NumberKind::PlaceOfUse, 'a'),
                new KnownIdentifier('M-2', NumberKind::Meter, 'b'),
            ],
        );

        self::assertNull($match->propertyId);
        self::assertSame('Its place-of-use identifiers belong to different properties', $match->reason);
    }

    public function testAnAddressTwoPropertiesHaveMatchesNeither(): void
    {
        $match = new PropertyMatcher()->match(
            [],
            '6720 Sampletown, Example utca 12. 2/5',
            [self::property('a', '2/5'), self::property('b', '2/5')],
            [],
        );

        self::assertSame(MatchedBy::Nothing, $match->by);
        self::assertStringStartsWith('Its place-of-use address fits several properties', (string) $match->reason);
    }

    public function testAnAddressWithoutFloorAndDoorMatchesOnlyTheOneFlatOfAHouse(): void
    {
        $matcher = new PropertyMatcher();
        $printed = '6720 Sampletown, Example utca 12.';

        self::assertSame('a', $matcher->match([], $printed, [self::property('a', '2/5')], [])->propertyId);
        $house = [self::property('a', '2/5'), self::property('b', '3/1')];
        self::assertNull($matcher->match([], $printed, $house, [])->propertyId);
    }

    public function testAnAccountNumberKnownForOnePropertyIsNoMatch(): void
    {
        $match = new PropertyMatcher()->match(
            [self::number(NumberKind::Customer, 'C-1')],
            null,
            [self::property('a', '2/5')],
            [new KnownIdentifier('C-1', NumberKind::Customer, 'a')],
        );

        self::assertNull($match->propertyId);
    }

    public function testTwoNumbersOfOnePropertyMatchIt(): void
    {
        $match = new PropertyMatcher()->match(
            [self::number(NumberKind::PlaceOfUse, 'P-1'), self::number(NumberKind::Meter, 'M-2')],
            null,
            [self::property('a', '2/5')],
            [
                new KnownIdentifier('P-1', NumberKind::PlaceOfUse, 'a'),
                new KnownIdentifier('M-2', NumberKind::Meter, 'a'),
            ],
        );

        self::assertSame('a', $match->propertyId);
        self::assertSame(MatchedBy::Identifier, $match->by);
    }

    public function testABillWithNoPlaceOfUseIsTheOwnersByALearnedNumber(): void
    {
        $match = new PropertyMatcher()->match(
            [self::number(NumberKind::Customer, 'C-1')],
            null,
            [self::property('a', '2/5')],
            [],
            [new PersonalIdentifier('C-1', NumberKind::Customer)],
        );

        self::assertTrue($match->personal);
        self::assertTrue($match->found());
        self::assertNull($match->propertyId);
        self::assertSame(MatchedBy::PersonalIdentifier, $match->by);
    }

    public function testABillWithAnUnknownPlaceOfUseNumberIsNeverTheOwnersByItsAccount(): void
    {
        $match = new PropertyMatcher()->match(
            [self::number(NumberKind::Meter, 'M-9'), self::number(NumberKind::Customer, 'C-1')],
            null,
            [self::property('a', '2/5')],
            [],
            [new PersonalIdentifier('C-1', NumberKind::Customer)],
        );

        self::assertFalse($match->found());
        self::assertSame('No known place-of-use identifier and no place-of-use address on it', $match->reason);
    }

    public function testABillWithNoPlaceOfUseAndNoLearnedNumberIsNoMatch(): void
    {
        $match = new PropertyMatcher()->match([self::number(NumberKind::Customer, 'C-2')], ' ', [], [], []);

        self::assertFalse($match->found());
        self::assertStringStartsWith('No place of use on it', (string) $match->reason);
    }

    private static function number(NumberKind $kind, string $value): FoundNumber
    {
        $number = FoundNumber::from($kind, $value);
        self::assertNotNull($number);

        return $number;
    }

    /** @param non-empty-string $id */
    private static function property(string $id, string $floorDoor): Property
    {
        $name = PropertyName::from("Flat $id");
        $address = Address::from('6720', 'Sampletown', 'Example utca', '12', $floorDoor);
        self::assertInstanceOf(PropertyName::class, $name);
        self::assertInstanceOf(Address::class, $address);

        return new Property($id, $name, $address, new DateTimeImmutable('2026-12-14'), null);
    }
}
