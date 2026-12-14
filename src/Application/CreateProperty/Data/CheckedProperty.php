<?php

declare(strict_types=1);

namespace App\Application\CreateProperty\Data;

use App\Domain\Address;
use App\Domain\PropertyName;

/** A new property's name and address, valid. */
final readonly class CheckedProperty
{
    public function __construct(public PropertyName $name, public Address $address)
    {
    }
}
