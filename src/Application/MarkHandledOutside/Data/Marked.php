<?php

declare(strict_types=1);

namespace App\Application\MarkHandledOutside\Data;

use App\Application\Views\BillView;

/** The bills marked. */
final readonly class Marked
{
    /** @param list<BillView> $bills */
    public function __construct(public array $bills)
    {
    }
}
