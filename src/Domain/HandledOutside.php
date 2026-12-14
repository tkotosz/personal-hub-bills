<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/**
 * A bill passed on (or settled, or deliberately not charged) outside the hub, before it kept
 * statements: no statement takes it, and it is not among the bills waiting to be passed on.
 */
final readonly class HandledOutside
{
    /** @param non-empty-string $note */
    private function __construct(public string $note, public DateTimeImmutable $at)
    {
    }

    public static function from(string $note, DateTimeImmutable $at): self|InvalidInput
    {
        $note = trim($note);

        return $note === '' || mb_strlen($note) > 500
            ? new InvalidInput('INVALID_NOTE', ['input', 'note'], 'A note is 1 to 500 characters.')
            : new self($note, $at);
    }
}
