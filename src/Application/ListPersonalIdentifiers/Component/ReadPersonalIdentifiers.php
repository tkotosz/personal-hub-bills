<?php

declare(strict_types=1);

namespace App\Application\ListPersonalIdentifiers\Component;

use App\Application\ListPersonalIdentifiers\Data\PersonalIdentifiersQuery;
use App\Application\Views\PersonalIdentifierList;
use App\Domain\PersonalIdentifiers;

/** The numbers learned from the owner's own bills. */
final readonly class ReadPersonalIdentifiers
{
    public function __construct(private PersonalIdentifiers $personal)
    {
    }

    public function __invoke(PersonalIdentifiersQuery $query): PersonalIdentifierList
    {
        return new PersonalIdentifierList($this->personal->all());
    }
}
