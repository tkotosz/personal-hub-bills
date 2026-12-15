<?php

declare(strict_types=1);

namespace App\Application\ForgetPersonalIdentifier\Data;

/** A number learned from the owner's own bills by mistake, as given. */
final readonly class PersonalIdentifierToForget
{
    public function __construct(public string $value)
    {
    }
}
