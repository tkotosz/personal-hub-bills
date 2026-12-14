<?php

declare(strict_types=1);

namespace App\Application\CreateProperty;

use App\Application\CreateProperty\Component\CheckProperty;
use App\Application\CreateProperty\Component\KeepProperty;
use App\Application\CreateProperty\Data\NewProperty;
use App\Application\Views\PropertyView;
use App\Domain\InvalidInput;
use App\Domain\NotAllowed;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: a new property, its name and address checked, kept. */
final readonly class CreateProperty
{
    /** @return Pipeline<NewProperty, PropertyView, InvalidInput|NotAllowed|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(NewProperty::class, 'Create property')
            ->pipe(CheckProperty::class)
            ->pipe(KeepProperty::class);
    }
}
