<?php

declare(strict_types=1);

namespace App\Application\Shared;

/** A one-off line for a statement, as given. */
final readonly class StatementLineInput
{
    public function __construct(public string $label, public int $amount)
    {
    }
}
