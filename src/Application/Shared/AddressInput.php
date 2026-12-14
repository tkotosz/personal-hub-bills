<?php

declare(strict_types=1);

namespace App\Application\Shared;

use App\Domain\Address;
use App\Domain\InvalidInput;

/** An address as it was given. */
final readonly class AddressInput
{
    public function __construct(
        public string $postcode,
        public string $city,
        public string $street,
        public string $number,
        public ?string $floorDoor,
    ) {
    }

    public function parse(): Address|InvalidInput
    {
        return Address::from($this->postcode, $this->city, $this->street, $this->number, $this->floorDoor);
    }
}
