<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use DateTimeZone;

use function Safe\preg_match;

/** A calendar day without a time: `2026-12-14`. Days compare by their text (ISO 8601 sorts as time does). */
final readonly class Day
{
    /** @param non-empty-string $iso `YYYY-MM-DD` */
    private function __construct(public string $iso)
    {
    }

    /** The day a `YYYY-MM-DD` text names, or null when it names none (`2026-02-30`, `14.12.2026`). */
    public static function from(string $text): ?self
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $text, $parts) !== 1 || !isset($parts[3])) {
            return null;
        }
        $year = (int) $parts[1];
        $month = (int) $parts[2];
        $day = (int) $parts[3];

        return $year >= 1900 && $year <= 2200 && checkdate($month, $day, $year)
            ? new self(sprintf('%04d-%02d-%02d', $year, $month, $day))
            : null;
    }

    /** The day a moment falls on in a time zone. */
    public static function ofMoment(DateTimeImmutable $moment, DateTimeZone $zone): self
    {
        return new self($moment->setTimezone($zone)->format('Y-m-d'));
    }

    public function month(): Month
    {
        return Month::of((int) substr($this->iso, 0, 4), (int) substr($this->iso, 5, 2));
    }

    /** Negative when this day is before the other, 0 when the same, positive after. */
    public function compare(self $other): int
    {
        return strcmp($this->iso, $other->iso);
    }

    public function equals(self $other): bool
    {
        return $this->iso === $other->iso;
    }

    /** @return non-empty-string */
    public function asString(): string
    {
        return $this->iso;
    }
}
