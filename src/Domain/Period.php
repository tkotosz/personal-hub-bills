<?php

declare(strict_types=1);

namespace App\Domain;

/** A bill's usage period: from a day to a day, both included, the second not before the first. */
final readonly class Period
{
    private function __construct(public Day $from, public Day $to)
    {
    }

    public static function from(Day $from, Day $to): ?self
    {
        return $to->compare($from) < 0 ? null : new self($from, $to);
    }

    public function equals(self $other): bool
    {
        return $this->from->equals($other->from) && $this->to->equals($other->to);
    }

    /** `2026-10-01 – 2026-10-31` */
    public function asString(): string
    {
        return $this->from->asString() . ' – ' . $this->to->asString();
    }
}
