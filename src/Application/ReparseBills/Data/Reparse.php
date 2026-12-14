<?php

declare(strict_types=1);

namespace App\Application\ReparseBills\Data;

/** One bill to read again, or (no id) every bill that is not parsed. */
final readonly class Reparse
{
    public function __construct(public ?string $billId)
    {
    }
}
