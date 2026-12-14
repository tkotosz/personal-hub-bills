<?php

declare(strict_types=1);

namespace App\Application\ShowProperty;

use App\Application\Shared\ById;
use App\Application\ShowProperty\Component\FindProperty;
use App\Application\Views\PropertyView;
use App\Domain\NotFound;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: one property, with its identifiers and recurring bills. */
final readonly class ShowProperty
{
    /** @return Pipeline<ById, PropertyView, NotFound|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ById::class, 'Show property')
            ->pipe(FindProperty::class);
    }
}
