<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * A property's address, entered when it is created: postcode, city, street, house number and,
 * for a flat, floor and door (`2/5`, `2. em. 5.`). Bills are matched to it by the place-of-use
 * address they print, compared loosely (`matches()`).
 */
final readonly class Address
{
    /** Words naming the kind of a street, left out when comparing (`Fő utca` and `Fő u.` are one). */
    private const array STREET_KINDS = [
        'utca', 'u', 'ut', 'utja', 'ter', 'tere', 'korut', 'krt', 'koz', 'sor', 'setany', 'stny', 'fasor', 'park',
        'lakotelep', 'ltp', 'sugarut', 'rakpart', 'dulo', 'telep', 'liget', 'lejto', 'udvar', 'street', 'st',
        'road', 'rd', 'avenue', 'ave', 'square', 'sq',
    ];

    /** Words around a floor and a door, left out (`2. emelet 5. ajtó` is `2`, `5`). */
    private const array UNIT_WORDS = ['em', 'emelet', 'ajto', 'a', 'lh', 'lph', 'lepcsohaz', 'floor', 'door', 'flat'];

    private const array ROMAN = [
        'i' => '1', 'ii' => '2', 'iii' => '3', 'iv' => '4', 'v' => '5', 'vi' => '6', 'vii' => '7', 'viii' => '8',
        'ix' => '9', 'x' => '10', 'xi' => '11', 'xii' => '12', 'fszt' => '0', 'fsz' => '0', 'foldszint' => '0',
    ];

    private function __construct(
        public string $postcode,
        public string $city,
        public string $street,
        public string $number,
        public ?string $floorDoor,
    ) {
    }

    /** The address from its parts, or what is wrong with them. */
    public static function from(
        string $postcode,
        string $city,
        string $street,
        string $number,
        ?string $floorDoor,
    ): self|InvalidInput {
        $postcode = trim($postcode);
        $city = trim($city);
        $street = trim($street);
        $number = trim($number);
        $floorDoor = $floorDoor === null || trim($floorDoor) === '' ? null : trim($floorDoor);
        foreach (['postcode' => $postcode, 'city' => $city, 'street' => $street, 'number' => $number] as $name => $v) {
            if ($v === '' || mb_strlen($v) > 100) {
                return new InvalidInput(
                    'INVALID_ADDRESS',
                    ['address', $name],
                    "The address needs a $name (at most 100 characters).",
                );
            }
        }
        if ($floorDoor !== null && mb_strlen($floorDoor) > 100) {
            return new InvalidInput(
                'INVALID_ADDRESS',
                ['address', 'floorDoor'],
                'A floor and door is at most 100 characters.',
            );
        }
        if (self::streetWords($street) === []) {
            return new InvalidInput(
                'INVALID_ADDRESS',
                ['address', 'street'],
                'The street needs a name, not only its kind.',
            );
        }

        return new self($postcode, $city, $street, $number, $floorDoor);
    }

    /**
     * Whether a place-of-use address printed on a bill is this one, compared loosely: the
     * postcode, the street's name (its kind left out), the house number right after it and, for a
     * flat, the floor and door right after that. A printed address that ends with the house number
     * (some bills leave the floor and door out) fits every flat of the house: the matcher then
     * takes it only when one property fits. Case, accents, abbreviations, punctuation and leading
     * zeros are ignored; the city is not compared (the postcode says it).
     */
    public function matches(string $printed): bool
    {
        $words = Words::of($printed);
        if (!in_array(strtolower($this->postcode), $words, true)) {
            return false;
        }
        $street = self::streetWords($this->street);
        $number = Words::of($this->number);
        $unit = self::unitWords($this->floorDoor ?? '');
        foreach (array_keys($words) as $start) {
            if (array_slice($words, $start, count($street)) !== $street) {
                continue;
            }
            $after = array_values(array_filter(
                array_slice($words, $start + count($street)),
                static fn (string $w): bool => !in_array($w, self::STREET_KINDS, true),
            ));
            if (array_slice($after, 0, count($number)) !== $number) {
                continue;
            }
            $rest = self::unitWords(implode(' ', array_slice($after, count($number))));
            if ($unit === [] || $rest === [] || array_slice($rest, 0, count($unit)) === $unit) {
                return true;
            }
        }

        return false;
    }

    public function equals(self $other): bool
    {
        return $this->asString() === $other->asString();
    }

    /** `1234 Sampletown, Sample utca 12. 2/5` */
    public function asString(): string
    {
        $unit = $this->floorDoor === null ? '' : " $this->floorDoor";

        return "$this->postcode $this->city, $this->street $this->number$unit";
    }

    /** @return list<string> */
    private static function streetWords(string $street): array
    {
        return array_values(array_filter(
            Words::of($street),
            static fn (string $w): bool => !in_array($w, self::STREET_KINDS, true),
        ));
    }

    /** @return list<string> the numbers of a floor and door, roman ones and the ground floor as digits */
    private static function unitWords(string $text): array
    {
        $words = array_map(static fn (string $w): string => self::ROMAN[$w] ?? $w, Words::of($text));

        return array_values(array_filter($words, static fn (string $w): bool => !in_array($w, self::UNIT_WORDS, true)));
    }
}
