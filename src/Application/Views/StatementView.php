<?php

declare(strict_types=1);

namespace App\Application\Views;

use App\Domain\Bill;
use App\Domain\Statement;
use App\Domain\StatementTotals;

/** A statement with its property's name, its bills and its totals (null when they cannot be added up). */
final readonly class StatementView
{
    /** @param array<string, Bill> $bills by id */
    public function __construct(
        public Statement $statement,
        public ?string $propertyName,
        public array $bills,
        public ?StatementTotals $totals,
    ) {
    }
}
