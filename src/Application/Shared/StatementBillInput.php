<?php

declare(strict_types=1);

namespace App\Application\Shared;

/** A bill for a statement, as given, and which amount it charges (null: the amount to pay). */
final readonly class StatementBillInput
{
    public function __construct(public string $billId, public ?string $charge = null)
    {
    }
}
