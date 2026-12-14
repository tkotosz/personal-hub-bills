<?php

declare(strict_types=1);

namespace App\Domain;

/** A page of bills, the latest usage period first, and how many there are in all. */
final readonly class BillPage
{
    /** @param list<Bill> $bills */
    public function __construct(public array $bills, public bool $hasNextPage, public int $totalCount)
    {
    }
}
