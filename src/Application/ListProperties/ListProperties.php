<?php

declare(strict_types=1);

namespace App\Application\ListProperties;

use App\Application\ListProperties\Component\ReadProperties;
use App\Application\ListProperties\Data\PropertiesQuery;
use App\Application\ListProperties\Data\PropertyList;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: the owner's properties. */
final readonly class ListProperties
{
    /** @return Pipeline<PropertiesQuery, PropertyList, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(PropertiesQuery::class, 'List properties')
            ->pipe(ReadProperties::class);
    }
}
