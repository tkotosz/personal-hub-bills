<?php

declare(strict_types=1);

namespace App\Application\CorrectBill\Data;

/** The fields of a bill corrected by hand, as given: each one given replaces the bill's (null: kept). */
final readonly class Correction
{
    public function __construct(
        public string $billId,
        public ?string $provider = null,
        public ?string $type = null,
        public ?string $number = null,
        public ?string $issuedOn = null,
        public ?string $periodFrom = null,
        public ?string $periodTo = null,
        public ?string $dueOn = null,
        public ?string $kind = null,
        public ?int $total = null,
        public ?int $amountToPay = null,
        public ?int $balance = null,
        public ?string $currency = null,
    ) {
    }
}
