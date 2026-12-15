<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * Which bills to list: each filter given narrows it. `periodFrom` / `periodTo`: bills whose
 * usage period overlaps those days; `inStatement`: in an active (not void) statement, or waiting to
 * be passed on (in none, not handled outside the hub, not the owner's own); `personal`: the owner's
 * own, or not.
 */
final readonly class BillQuery
{
    public function __construct(
        public ?string $propertyId = null,
        public ?BillState $state = null,
        public ?BillType $type = null,
        public ?string $provider = null,
        public ?Day $periodFrom = null,
        public ?Day $periodTo = null,
        public ?bool $inStatement = null,
        public ?bool $personal = null,
    ) {
    }
}
