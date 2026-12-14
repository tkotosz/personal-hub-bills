<?php

declare(strict_types=1);

namespace App\Application\CreateProperty\Component;

use App\Application\CreateProperty\Data\CheckedProperty;
use App\Application\CreateProperty\Data\NewProperty;
use App\Domain\InvalidInput;
use App\Domain\PropertyName;

/** The name and the address checked. */
final readonly class CheckProperty
{
    public function __invoke(NewProperty $new): CheckedProperty|InvalidInput
    {
        $name = PropertyName::from($new->name);
        if ($name instanceof InvalidInput) {
            return $name;
        }
        $address = $new->address->parse();

        return $address instanceof InvalidInput ? $address : new CheckedProperty($name, $address);
    }
}
