<?php

declare(strict_types=1);

namespace App\Application\ListProperties\Component;

use App\Application\ListProperties\Data\PropertiesQuery;
use App\Application\ListProperties\Data\PropertyList;
use App\Application\Views\Views;
use App\Domain\Properties;
use App\Domain\Property;

/** The properties by name, archived ones only when asked. */
final readonly class ReadProperties
{
    public function __construct(private Properties $properties, private Views $views)
    {
    }

    public function __invoke(PropertiesQuery $query): PropertyList
    {
        $properties = array_values(array_filter(
            $this->properties->all(),
            static fn (Property $p): bool => $query->archivedToo || !$p->isArchived(),
        ));

        return new PropertyList(array_map($this->views->property(...), $properties));
    }
}
