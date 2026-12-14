<?php

declare(strict_types=1);

namespace App\Domain;

/** A one-off line of a statement that is no bill (a repair shared with the tenant): a label and an amount. */
final readonly class StatementLine
{
    /** @param non-empty-string $label */
    private function __construct(public string $label, public int $amount)
    {
    }

    public static function from(string $label, int $amount): self|InvalidInput
    {
        $label = trim($label);

        return $label === '' || mb_strlen($label) > 200
            ? new InvalidInput('INVALID_LINE', ['lines', 'label'], 'A line needs a label of 1 to 200 characters.')
            : new self($label, $amount);
    }
}
