<?php

declare(strict_types=1);

namespace App\Application\CreateProperty\Component;

use App\Application\CreateProperty\Data\CheckedProperty;
use App\Application\Shared\PropertyNames;
use App\Application\Views\PropertyView;
use App\Application\Views\Views;
use App\Domain\Ids;
use App\Domain\NotAllowed;
use App\Domain\Properties;
use App\Domain\Property;
use Psr\Clock\ClockInterface;

/** The property kept under a new id, unless another property has its name. */
final readonly class KeepProperty
{
    public function __construct(
        private Properties $properties,
        private PropertyNames $names,
        private Ids $ids,
        private ClockInterface $clock,
        private Views $views,
    ) {
    }

    public function __invoke(CheckedProperty $checked): PropertyView|NotAllowed
    {
        $taken = $this->names->taken($checked->name, null);
        if ($taken !== null) {
            return $taken;
        }
        $property = new Property($this->ids->next(), $checked->name, $checked->address, $this->clock->now(), null);
        $this->properties->save($property);

        return $this->views->property($property);
    }
}
