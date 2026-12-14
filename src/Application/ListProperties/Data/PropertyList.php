<?php

declare(strict_types=1);

namespace App\Application\ListProperties\Data;

use App\Application\Views\PropertyView;

/** The properties, by name. */
final readonly class PropertyList
{
    /** @param list<PropertyView> $properties */
    public function __construct(public array $properties)
    {
    }
}
