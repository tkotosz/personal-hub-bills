<?php

declare(strict_types=1);

namespace App\Domain\Parsing;

use App\Domain\BillType;
use App\Domain\FoundNumber;

/** What a parser recognizes on a bill before reading it: the provider, the bill's type, its numbers with their kinds, the place-of-use address. */
final readonly class Identification
{
    /** @param list<FoundNumber> $numbers */
    public function __construct(
        public string $provider,
        public BillType $type,
        public array $numbers,
        public ?string $placeAddress,
    ) {
    }
}
