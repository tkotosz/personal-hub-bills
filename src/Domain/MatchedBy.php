<?php

declare(strict_types=1);

namespace App\Domain;

/** How a bill's property was found, if it was. */
enum MatchedBy
{
    case Identifier;
    case Address;
    case Nothing;
}
