<?php

declare(strict_types=1);

namespace App\Domain;

use function Safe\preg_replace;

/** A number found on a bill, with its kind. Spaces are left out, so `HU 000 123` and `HU000123` are one. */
final readonly class FoundNumber
{
    /** @param non-empty-string $value */
    private function __construct(public NumberKind $kind, public string $value)
    {
    }

    public static function from(NumberKind $kind, string $value): ?self
    {
        $value = mb_strtoupper(preg_replace('/\s+/u', '', $value));

        return $value === '' || mb_strlen($value) > 100 ? null : new self($kind, $value);
    }

    public function equals(self $other): bool
    {
        return $this->kind === $other->kind && $this->value === $other->value;
    }
}
