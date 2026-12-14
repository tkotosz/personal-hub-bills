<?php

declare(strict_types=1);

namespace App\Application\CreateStatement\Data;

use App\Application\Shared\StatementBillInput;
use App\Application\Shared\StatementLineInput;

/** A new draft statement, as given. */
final readonly class NewStatement
{
    /**
     * @param list<StatementBillInput> $bills
     * @param list<StatementLineInput> $lines
     */
    public function __construct(
        public string $propertyId,
        public string $month,
        public array $bills,
        public array $lines,
        public ?string $message,
    ) {
    }
}
