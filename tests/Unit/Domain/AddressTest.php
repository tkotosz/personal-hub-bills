<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\Address;
use App\Domain\InvalidInput;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The loose comparison of a printed place-of-use address with a property's address. */
final class AddressTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function theSameFlat(): iterable
    {
        yield 'as entered' => ['6720 Sampletown, Example utca 12. 2/5'];
        yield 'the street kind abbreviated' => ['6720 Sampletown, Example u. 12. 2/5'];
        yield 'floor and door in words' => ['6720 Sampletown, Example utca 12. 2. em. 5. ajtó'];
        yield 'a roman floor' => ['6720 SAMPLETOWN, EXAMPLE UTCA 12. II. emelet 5.'];
        yield 'the postcode last' => ['Example utca 12 2/5, Sampletown 6720'];
        yield 'commas and dots anywhere' => ['6720, Sampletown; Example-utca 12., 2./5.'];
        yield 'leading zeros' => ['6720 Sampletown Example utca 12. 02 em. 05'];
        yield 'floor and door left out' => ['6720 Sampletown, Example utca 12.'];
        yield 'a door written A:5 and the lot number after it' => [
            '6720 Sampletown, Example u., 12. 2.em A:5. Hrsz:1234/5/A/5',
        ];
    }

    /** @return iterable<string, array{string}> */
    public static function anotherPlace(): iterable
    {
        yield 'another door' => ['6720 Sampletown, Example utca 12. 2/6'];
        yield 'another floor' => ['6720 Sampletown, Example utca 12. 3/5'];
        yield 'another house' => ['6720 Sampletown, Example utca 14. 2/5'];
        yield 'another street' => ['6720 Sampletown, Sample utca 12. 2/5'];
        yield 'another postcode' => ['6721 Sampletown, Example utca 12. 2/5'];
        yield 'nothing' => [''];
    }

    #[DataProvider('theSameFlat')]
    public function testTheSameFlatPrintedOtherwiseMatches(string $printed): void
    {
        self::assertTrue(self::flat()->matches($printed));
    }

    #[DataProvider('anotherPlace')]
    public function testAnotherPlaceDoesNotMatch(string $printed): void
    {
        self::assertFalse(self::flat()->matches($printed));
    }

    public function testAHouseMatchesWhateverFollowsItsNumber(): void
    {
        $house = Address::from('6721', 'Sampletown', 'Fő út', '4/A', null);
        self::assertInstanceOf(Address::class, $house);

        self::assertTrue($house->matches('6721 Sampletown, Fő u. 4/A'));
        self::assertTrue($house->matches('6721 SAMPLETOWN FO UT 4 A'));
        self::assertFalse($house->matches('6721 Sampletown, Fő út 4/B'));
    }

    public function testAGroundFloorIsFloorZero(): void
    {
        $flat = Address::from('6720', 'Sampletown', 'Example utca', '12', 'fszt. 1');
        self::assertInstanceOf(Address::class, $flat);

        self::assertTrue($flat->matches('6720 Sampletown, Example utca 12. földszint 1.'));
        self::assertTrue($flat->matches('6720 Sampletown, Example utca 12. 0/1'));
    }

    public function testAnAddressNeedsItsParts(): void
    {
        self::assertInstanceOf(InvalidInput::class, Address::from('', 'Sampletown', 'Example utca', '12', null));
        self::assertInstanceOf(InvalidInput::class, Address::from('6720', 'Sampletown', 'utca', '12', null));
        self::assertInstanceOf(InvalidInput::class, Address::from('6720', 'Sampletown', 'Example utca', ' ', null));
    }

    private static function flat(): Address
    {
        $flat = Address::from('6720', 'Sampletown', 'Example utca', '12', '2/5');
        self::assertInstanceOf(Address::class, $flat);

        return $flat;
    }
}
