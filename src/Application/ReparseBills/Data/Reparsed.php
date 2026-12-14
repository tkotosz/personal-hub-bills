<?php

declare(strict_types=1);

namespace App\Application\ReparseBills\Data;

use App\Application\Views\BillView;

/** The bills read again, as they are now. */
final readonly class Reparsed
{
    /** @param list<BillView> $bills */
    public function __construct(public array $bills)
    {
    }
}
