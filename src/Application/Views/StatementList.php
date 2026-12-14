<?php

declare(strict_types=1);

namespace App\Application\Views;

/** A page of statements. */
final readonly class StatementList
{
    /** @param list<StatementView> $statements */
    public function __construct(public array $statements, public bool $hasNextPage, public int $totalCount)
    {
    }
}
