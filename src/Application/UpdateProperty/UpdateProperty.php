<?php

declare(strict_types=1);

namespace App\Application\UpdateProperty;

use App\Application\UpdateProperty\Component\ChangeProperty;
use App\Application\UpdateProperty\Data\PropertyChange;
use App\Application\Views\PropertyView;
use App\Domain\InvalidInput;
use App\Domain\NotAllowed;
use App\Domain\NotFound;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: a property renamed, or its address corrected. */
final readonly class UpdateProperty
{
    /** @return Pipeline<PropertyChange, PropertyView, NotFound|InvalidInput|NotAllowed|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(PropertyChange::class, 'Update property')
            ->pipe(ChangeProperty::class);
    }
}
