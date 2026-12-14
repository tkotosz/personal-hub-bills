<?php

declare(strict_types=1);

namespace App\Application\Shared;

use App\Domain\NotAllowed;
use App\Domain\Properties;
use App\Domain\PropertyName;
use RuntimeException;

/** Whether a name is free: no other property has it (case ignored), archived ones included. */
final readonly class PropertyNames
{
    public function __construct(private Properties $properties)
    {
    }

    /** @throws RuntimeException */
    public function taken(PropertyName $name, ?string $exceptId): ?NotAllowed
    {
        foreach ($this->properties->all() as $property) {
            if ($property->id !== $exceptId && $property->name->equals($name)) {
                return new NotAllowed('NAME_TAKEN', "Another property is called {$property->name->asString()}");
            }
        }

        return null;
    }
}
