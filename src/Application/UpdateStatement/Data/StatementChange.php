<?php

declare(strict_types=1);

namespace App\Application\UpdateStatement\Data;

use App\Application\Shared\StatementBillInput;
use App\Application\Shared\StatementLineInput;

/** A draft's new bills, lines or message (null: kept; an empty message: none). */
final readonly class StatementChange
{
    /**
     * @param list<StatementBillInput>|null $bills
     * @param list<StatementLineInput>|null $lines
     */
    public function __construct(public string $id, public ?array $bills, public ?array $lines, public ?string $message)
    {
    }
}
