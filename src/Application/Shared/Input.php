<?php

declare(strict_types=1);

namespace App\Application\Shared;

use App\Domain\BillKind;
use App\Domain\BillState;
use App\Domain\BillType;
use App\Domain\Charge;
use App\Domain\Day;
use App\Domain\Frequency;
use App\Domain\InvalidInput;
use App\Domain\Month;
use App\Domain\Period;
use App\Domain\StatementStatus;

/** What a use case is given, parsed into values: each gives the value or why it is not one. */
final readonly class Input
{
    /** @param list<string> $path */
    public static function day(string $text, array $path): Day|InvalidInput
    {
        return Day::from($text) ?? new InvalidInput('INVALID_DATE', $path, "Not a day (YYYY-MM-DD): $text");
    }

    /** @param list<string> $path */
    public static function month(string $text, array $path): Month|InvalidInput
    {
        return Month::from($text) ?? new InvalidInput('INVALID_MONTH', $path, "Not a month (YYYY-MM): $text");
    }

    /** @param list<string> $path */
    public static function period(string $from, string $to, array $path): Period|InvalidInput
    {
        $start = self::day($from, [...$path, 'periodFrom']);
        if ($start instanceof InvalidInput) {
            return $start;
        }
        $end = self::day($to, [...$path, 'periodTo']);
        if ($end instanceof InvalidInput) {
            return $end;
        }

        return Period::from($start, $end)
            ?? new InvalidInput('INVALID_PERIOD', $path, 'A usage period ends on or after the day it starts.');
    }

    /** @param list<string> $path */
    public static function type(string $text, array $path): BillType|InvalidInput
    {
        return BillType::tryFrom($text) ?? new InvalidInput('INVALID_TYPE', $path, "Not a bill type: $text");
    }

    /** @param list<string> $path */
    public static function frequency(string $text, array $path): Frequency|InvalidInput
    {
        return Frequency::tryFrom($text) ?? new InvalidInput('INVALID_FREQUENCY', $path, "Not a frequency: $text");
    }

    /** @param list<string> $path */
    public static function kind(string $text, array $path): BillKind|InvalidInput
    {
        return BillKind::tryFrom($text) ?? new InvalidInput('INVALID_KIND', $path, "Not a bill kind: $text");
    }

    /** @param list<string> $path */
    public static function state(string $text, array $path): BillState|InvalidInput
    {
        return BillState::tryFrom($text) ?? new InvalidInput('INVALID_STATE', $path, "Not a bill state: $text");
    }

    /** @param list<string> $path */
    public static function status(string $text, array $path): StatementStatus|InvalidInput
    {
        return StatementStatus::tryFrom($text)
            ?? new InvalidInput('INVALID_STATUS', $path, "Not a statement status: $text");
    }

    /** @param list<string> $path */
    public static function charge(string $text, array $path): Charge|InvalidInput
    {
        return Charge::tryFrom($text) ?? new InvalidInput('INVALID_CHARGE', $path, "Not an amount to charge: $text");
    }

    /** @param list<string> $path */
    public static function amount(int $amount, array $path): int|InvalidInput
    {
        return $amount < 0 ? new InvalidInput('INVALID_AMOUNT', $path, 'An amount is 0 or more.') : $amount;
    }

    /**
     * A label: 1 to 200 characters, not only spaces.
     *
     * @param list<string> $path
     * @return non-empty-string|InvalidInput
     */
    public static function label(string $text, array $path): string|InvalidInput
    {
        $text = trim($text);

        return $text === '' || mb_strlen($text) > 200
            ? new InvalidInput('INVALID_LABEL', $path, 'A label is 1 to 200 characters.')
            : $text;
    }

    /**
     * A currency code: three capital letters (`HUF`).
     *
     * @param list<string> $path
     */
    public static function currency(string $text, array $path): string|InvalidInput
    {
        return strlen($text) === 3 && strtoupper($text) === $text && ctype_alpha($text)
            ? $text
            : new InvalidInput('INVALID_CURRENCY', $path, "Not a currency code (HUF): $text");
    }
}
