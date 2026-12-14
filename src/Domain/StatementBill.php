<?php

declare(strict_types=1);

namespace App\Domain;

/** A bill in a statement, and which of its amounts is charged. */
final readonly class StatementBill
{
    /** @param non-empty-string $billId */
    public function __construct(public string $billId, public Charge $charge)
    {
    }
}
