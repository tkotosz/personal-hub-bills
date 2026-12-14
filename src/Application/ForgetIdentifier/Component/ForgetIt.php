<?php

declare(strict_types=1);

namespace App\Application\ForgetIdentifier\Component;

use App\Application\ForgetIdentifier\Data\IdentifierToForget;
use App\Application\Views\PropertyView;
use App\Application\Views\Views;
use App\Domain\FoundNumber;
use App\Domain\NotFound;
use App\Domain\NumberKind;
use App\Domain\Properties;

/**
 * The property forgets the identifier (spaces and case as bills print them ignored): a bill matched
 * to the wrong property and moved by hand made it known for both, so ambiguous and no longer used;
 * forgotten on the wrong one, it identifies the right one again. The bills stay where they are.
 */
final readonly class ForgetIt
{
    public function __construct(private Properties $properties, private Views $views)
    {
    }

    public function __invoke(IdentifierToForget $forget): PropertyView|NotFound
    {
        $property = $this->properties->get($forget->propertyId);
        if ($property === null) {
            return NotFound::property($forget->propertyId);
        }
        $number = FoundNumber::from(NumberKind::PlaceOfUse, $forget->value);
        if ($number === null || !$this->properties->forget($property->id, $number->value)) {
            return new NotFound($forget->value, "{$property->name->asString()} does not know the identifier");
        }

        return $this->views->property($property);
    }
}
