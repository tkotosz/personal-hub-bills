<?php

declare(strict_types=1);

namespace App\Application\UpdateProperty\Data;

use App\Application\Shared\AddressInput;

/** A property's new name, new address, or both (null: kept). */
final readonly class PropertyChange
{
    public function __construct(public string $id, public ?string $name, public ?AddressInput $address)
    {
    }
}
