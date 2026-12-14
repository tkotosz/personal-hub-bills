<?php

declare(strict_types=1);

namespace App\Application\Views;

use App\Domain\Bill;

/** A bill with its property's name and the active statement it is in. */
final readonly class BillView
{
    public function __construct(public Bill $bill, public ?string $propertyName, public ?StatementRef $statement)
    {
    }
}
