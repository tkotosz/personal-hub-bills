<?php

declare(strict_types=1);

namespace App\Application\CreateProperty\Data;

use App\Application\Shared\AddressInput;

/** A new property: its name and address, as given. */
final readonly class NewProperty
{
    public function __construct(public string $name, public AddressInput $address)
    {
    }
}
