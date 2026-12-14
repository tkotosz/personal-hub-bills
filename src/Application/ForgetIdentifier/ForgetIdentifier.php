<?php

declare(strict_types=1);

namespace App\Application\ForgetIdentifier;

use App\Application\ForgetIdentifier\Component\ForgetIt;
use App\Application\ForgetIdentifier\Data\IdentifierToForget;
use App\Application\Views\PropertyView;
use App\Domain\NotFound;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: a place-of-use identifier a property learned by mistake, forgotten. */
final readonly class ForgetIdentifier
{
    /** @return Pipeline<IdentifierToForget, PropertyView, NotFound|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(IdentifierToForget::class, 'Forget identifier')
            ->pipe(ForgetIt::class);
    }
}
