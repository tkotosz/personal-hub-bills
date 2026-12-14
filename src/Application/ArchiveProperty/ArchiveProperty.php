<?php

declare(strict_types=1);

namespace App\Application\ArchiveProperty;

use App\Application\ArchiveProperty\Component\ArchiveIt;
use App\Application\Shared\ById;
use App\Application\Views\PropertyView;
use App\Domain\NotFound;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: a property archived. */
final readonly class ArchiveProperty
{
    /** @return Pipeline<ById, PropertyView, NotFound|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ById::class, 'Archive property')
            ->pipe(ArchiveIt::class);
    }
}
