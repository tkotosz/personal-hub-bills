<?php

declare(strict_types=1);

namespace App\Application\ForgetPersonalIdentifier;

use App\Application\ForgetPersonalIdentifier\Component\ForgetPersonally;
use App\Application\ForgetPersonalIdentifier\Data\PersonalIdentifierToForget;
use App\Application\Views\PersonalIdentifierList;
use App\Domain\NotFound;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: a number the owner's own bills taught by mistake, forgotten. */
final readonly class ForgetPersonalIdentifier
{
    /** @return Pipeline<PersonalIdentifierToForget, PersonalIdentifierList, NotFound|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(PersonalIdentifierToForget::class, 'Forget personal identifier')
            ->pipe(ForgetPersonally::class);
    }
}
