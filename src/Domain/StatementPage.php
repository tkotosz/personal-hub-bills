<?php

declare(strict_types=1);

namespace App\Domain;

/** A page of statements, the latest month first, and how many there are in all. */
final readonly class StatementPage
{
    /** @param list<Statement> $statements */
    public function __construct(public array $statements, public bool $hasNextPage, public int $totalCount)
    {
    }
}
