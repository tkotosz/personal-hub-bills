<?php

declare(strict_types=1);

namespace App\Domain\Parsing;

use App\Domain\BillFields;

/**
 * Knows one provider's bill layout. It answers two questions: is this bill mine (from its text),
 * and what does it say. Its name and version are kept on every bill it reads.
 */
interface Parser
{
    /** @return non-empty-string */
    public function name(): string;

    public function version(): int;

    public function recognizes(BillText $text): bool;

    public function identify(BillText $text): Identification;

    /** The fields it could read; the ones it could not are null. */
    public function read(BillText $text): BillFields;
}
