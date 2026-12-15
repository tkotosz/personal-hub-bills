<?php

declare(strict_types=1);

namespace App\Application\ListBills\Data;

/** Which bills to list, as asked: each filter given narrows it; a page from an offset. */
final readonly class BillsQuery
{
    public function __construct(
        public int $first,
        public int $offset,
        public ?string $propertyId = null,
        public ?string $state = null,
        public ?string $type = null,
        public ?string $provider = null,
        public ?string $periodFrom = null,
        public ?string $periodTo = null,
        public ?bool $inStatement = null,
        public ?bool $personal = null,
    ) {
    }
}
