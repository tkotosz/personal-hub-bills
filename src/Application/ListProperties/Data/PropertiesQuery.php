<?php

declare(strict_types=1);

namespace App\Application\ListProperties\Data;

/** Which properties to list: the archived ones too, or not. */
final readonly class PropertiesQuery
{
    public function __construct(public bool $archivedToo)
    {
    }
}
