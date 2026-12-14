<?php

declare(strict_types=1);

namespace App\Application\ShowProperty\Component;

use App\Application\Shared\ById;
use App\Application\Views\PropertyView;
use App\Application\Views\Views;
use App\Domain\NotFound;
use App\Domain\Properties;

/** A property by its id. */
final readonly class FindProperty
{
    public function __construct(private Properties $properties, private Views $views)
    {
    }

    public function __invoke(ById $ref): PropertyView|NotFound
    {
        $property = $this->properties->get($ref->id);

        return $property === null ? NotFound::property($ref->id) : $this->views->property($property);
    }
}
