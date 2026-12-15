<?php

declare(strict_types=1);

namespace App\Domain;

/** How a bill's place was found (a property, or the owner's own), if it was. */
enum MatchedBy
{
    case Identifier;
    case Address;
    case PersonalIdentifier;
    case Nothing;
}
