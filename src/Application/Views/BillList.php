<?php

declare(strict_types=1);

namespace App\Application\Views;

/** A page of bills. */
final readonly class BillList
{
    /** @param list<BillView> $bills */
    public function __construct(public array $bills, public bool $hasNextPage, public int $totalCount)
    {
    }
}
