<?php

declare(strict_types=1);

namespace App\Application\Views;

use App\Domain\NumberKind;

/** A place-of-use identifier learned for a property, and whether it is ambiguous (known for another property too: not used). */
final readonly class IdentifierView
{
    public function __construct(public string $value, public NumberKind $kind, public bool $ambiguous)
    {
    }
}
