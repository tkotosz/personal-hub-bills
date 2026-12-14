<?php

declare(strict_types=1);

namespace App\Application\Views;

use App\Domain\Month;
use App\Domain\StatementStatus;

/** The active statement a bill is in. */
final readonly class StatementRef
{
    public function __construct(public string $id, public Month $month, public StatementStatus $status)
    {
    }
}
