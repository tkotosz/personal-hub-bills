<?php

declare(strict_types=1);

namespace App\Application\ListStatements\Data;

/** Which statements to list, as asked; a page from an offset. */
final readonly class StatementsQuery
{
    public function __construct(
        public int $first,
        public int $offset,
        public ?string $propertyId = null,
        public ?string $status = null,
    ) {
    }
}
