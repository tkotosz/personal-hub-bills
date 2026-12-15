<?php

declare(strict_types=1);

namespace App\Application\ListPersonalIdentifiers;

use App\Application\ListPersonalIdentifiers\Component\ReadPersonalIdentifiers;
use App\Application\ListPersonalIdentifiers\Data\PersonalIdentifiersQuery;
use App\Application\Views\PersonalIdentifierList;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: the numbers that identify the owner's own bills. */
final readonly class ListPersonalIdentifiers
{
    /** @return Pipeline<PersonalIdentifiersQuery, PersonalIdentifierList, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(PersonalIdentifiersQuery::class, 'List personal identifiers')
            ->pipe(ReadPersonalIdentifiers::class);
    }
}
