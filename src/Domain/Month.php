<?php

declare(strict_types=1);

namespace App\Domain;

use LogicException;
use Safe\DateTimeImmutable;

use function Safe\preg_match;

/** A calendar month, `2026-12`: the month a statement is for, the month of a recurring bill. */
final readonly class Month
{
    private function __construct(public int $year, public int $month)
    {
    }

    /** `2026-12`, or null when the text is no month. */
    public static function from(string $text): ?self
    {
        if (preg_match('/^(\d{4})-(\d{2})$/', $text, $parts) !== 1 || !isset($parts[2])) {
            return null;
        }
        $year = (int) $parts[1];
        $month = (int) $parts[2];

        return $year >= 1900 && $year <= 2200 && $month >= 1 && $month <= 12 ? new self($year, $month) : null;
    }

    /** A month from its numbers; a month number out of 1–12 carries into the years. */
    public static function of(int $year, int $month): self
    {
        $index = $year * 12 + $month - 1;
        $number = (($index % 12) + 12) % 12;

        return new self(intdiv($index - $number, 12), $number + 1);
    }

    public function plus(int $months): self
    {
        return self::of($this->year, $this->month + $months);
    }

    /** Months from this one to the other (negative when the other is earlier). */
    public function until(self $other): int
    {
        return ($other->year * 12 + $other->month) - ($this->year * 12 + $this->month);
    }

    public function isBefore(self $other): bool
    {
        return $this->until($other) > 0;
    }

    public function equals(self $other): bool
    {
        return $this->year === $other->year && $this->month === $other->month;
    }

    public function firstDay(): Day
    {
        return Day::from(sprintf('%04d-%02d-01', $this->year, $this->month))
            ?? throw new LogicException('A month always has a first day');
    }

    public function lastDay(): Day
    {
        $last = (int) new DateTimeImmutable(sprintf('%04d-%02d-01', $this->year, $this->month))->format('t');

        return Day::from(sprintf('%04d-%02d-%02d', $this->year, $this->month, $last))
            ?? throw new LogicException('A month always has a last day');
    }

    /** The whole month as a usage period. */
    public function period(): Period
    {
        return Period::from($this->firstDay(), $this->lastDay())
            ?? throw new LogicException('A month is a period');
    }

    /** @return non-empty-string */
    public function asString(): string
    {
        return sprintf('%04d-%02d', $this->year, $this->month);
    }
}
