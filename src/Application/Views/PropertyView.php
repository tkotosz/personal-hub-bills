<?php

declare(strict_types=1);

namespace App\Application\Views;

use App\Domain\Property;
use App\Domain\RecurringBill;

/** A property with the identifiers learned for it and its recurring bills. */
final readonly class PropertyView
{
    /**
     * @param list<IdentifierView> $identifiers
     * @param list<RecurringBill> $recurring
     */
    public function __construct(public Property $property, public array $identifiers, public array $recurring)
    {
    }
}
