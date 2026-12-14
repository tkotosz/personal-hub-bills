<?php

declare(strict_types=1);

namespace App\Domain\Parsing;

use App\Domain\BillKind;
use App\Domain\Day;
use App\Domain\FoundNumber;
use App\Domain\NumberKind;
use App\Domain\Period;

use function Safe\preg_match;
use function Safe\preg_match_all;
use function Safe\preg_replace;
use function Safe\preg_split;

/**
 * What Hungarian utility bills print alike, as `pdftotext -layout` gives it: the labels of the
 * bill's number, dates, period, amounts, the numbers with their kinds and the place-of-use
 * address. The parsers use these; what differs by provider stays in each parser.
 */
final readonly class HungarianBill
{
    /** Labels of the numbers a bill prints, and what each is. A label is followed by a colon. */
    private const array NUMBER_LABELS = [
        'Felhasználási hely[ -]azonosító(?:ja| száma)?' => NumberKind::PlaceOfUse,
        'Fogyasztási hely azonosító(?:ja)?' => NumberKind::PlaceOfUse,
        'POD(?: azonosító)?' => NumberKind::Meter,
        'Mérési pont azonosító(?:ja)?' => NumberKind::Meter,
        'Mérő(?:óra)? gyári száma' => NumberKind::Meter,
        'Szerződéses folyószámla(?: ?szám)?' => NumberKind::ContractAccount,
        'Folyószámla ?szám' => NumberKind::ContractAccount,
        'Szerződés ?szám' => NumberKind::ContractAccount,
        'Ügyfél ?azonosító' => NumberKind::Customer,
        'Ügyfélszám' => NumberKind::Customer,
        'Vevő(?: \([Ff]izető\))? azonosító(?: száma)?' => NumberKind::Customer,
        'Felhasználó azonosító(?:ja)?' => NumberKind::Customer,
        'Fizető azonosító' => NumberKind::Payer,
    ];

    /** The bill's own number (`Számla sorszáma`). */
    public static function number(string $text): ?string
    {
        return self::first('/Számla sorszáma:?\s*([0-9A-Z][0-9A-Z\/\-]*)/u', $text);
    }

    public static function issuedOn(string $text): ?Day
    {
        return self::day(self::first('/Számla kelte:?\s*(\d{4}[.\-]\d{2}[.\-]\d{2})/u', $text));
    }

    public static function dueOn(string $text): ?Day
    {
        return self::day(self::first('/Fizetési határid.:?\s*(\d{4}[.\-]\d{2}[.\-]\d{2})/u', $text));
    }

    /**
     * The usage period: `Elszámolt időszak` or `Elszámolási időszak`, `2026.10.09. - 2026.11.08`. The
     * `ő` may come out of a PDF's font as another character: any one is taken there.
     */
    public static function period(string $text): ?Period
    {
        if (
            preg_match(
                '/(?:Elszámolt|Elszámolási|Számlázott) id.szak:?\s+(\d{4}[.\-]\d{2}[.\-]\d{2})\.?\s*-\s*'
                . '(\d{4}[.\-]\d{2}[.\-]\d{2})/u',
                $text,
                $match,
            ) !== 1
        ) {
            return null;
        }
        $from = self::day($match[1] ?? null);
        $to = self::day($match[2] ?? null);

        return $from === null || $to === null ? null : Period::from($from, $to);
    }

    /** A settlement (`elszámoló számla`), a partial bill (`1. részszámla`), or else a regular one. */
    public static function kind(string $text): BillKind
    {
        return match (true) {
            mb_stripos($text, 'elszámoló számla') !== false => BillKind::Settlement,
            preg_match('/\d+\. (?:sz\. )?részszámla/u', $text) === 1 => BillKind::Partial,
            default => BillKind::Regular,
        };
    }

    /** The amount to pay: from the layout text, or else the raw text (where poppler may join the words). */
    public static function amountToPay(string $layout, string $raw): ?int
    {
        $value = self::first('/Fizetendő összeg:?\s+(-?\d[\d .]*\d|-?\d)/u', $layout);
        if ($value === null && preg_match_all('/Fizetend.\s?összeg:\s*(-?\d+(?: \d{3})*)/u', $raw, $all) > 0) {
            $value = $all[1][count($all[1]) - 1];
        }

        return $value === null ? null : self::forints($value);
    }

    /** The account's balance when the bill was issued, when the bill prints it. */
    public static function balance(string $text): ?int
    {
        $value = self::first('/egyenlege a számla kibocsátásakor:?\s*(-?[\d .]*\d)\s*Ft/u', $text);

        return $value === null ? null : self::forints($value);
    }

    /**
     * The fields of the `Számla összesen` line (net, VAT, gross), split where two or more spaces
     * part them.
     *
     * @return list<string>
     */
    public static function totalLine(string $text): array
    {
        $line = self::first('/Számla összesen:?[ \t]*([^\n]*)/u', $text) ?? '';

        return array_values(array_filter(
            array_map(trim(...), preg_split('/\s{2,}/u', $line)),
            static fn (string $field): bool => $field !== '',
        ));
    }

    /**
     * The numbers printed after their labels, each with its kind, in the order of the labels.
     *
     * @return list<FoundNumber>
     */
    public static function numbers(string $text): array
    {
        $found = [];
        foreach (self::NUMBER_LABELS as $label => $kind) {
            $pattern = '/(?:^|\s)' . $label . ':[ \t]*([0-9A-Z][0-9A-Z\-\/]*(?: [0-9A-Z\-\/]+)*)/um';
            if (preg_match_all($pattern, $text, $matches) === 0) {
                continue;
            }
            foreach ($matches[1] as $value) {
                $number = preg_match('/\d/', $value) === 1 ? FoundNumber::from($kind, $value) : null;
                if ($number !== null && !self::has($found, $number)) {
                    $found[] = $number;
                }
            }
        }

        return $found;
    }

    /** @param list<FoundNumber> $numbers */
    private static function has(array $numbers, FoundNumber $number): bool
    {
        foreach ($numbers as $had) {
            if ($had->equals($number)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The place-of-use address (`Felhasználási hely címe`), up to the end of its column. Some
     * layouts print the postcode and city after the label and the street on the next line, in the
     * label's column: that line is taken too, unless it starts with another label.
     */
    public static function placeAddress(string $text): ?string
    {
        $lines = explode("\n", $text);
        foreach ($lines as $i => $line) {
            $label = '/^(.*?)(?:Felhasználási|Fogyasztási) hely(?:ének)? címe:?[ \t]*(.*)$/u';
            if (preg_match($label, $line, $parts) !== 1 || !isset($parts[2])) {
                continue;
            }
            $column = mb_strlen($parts[1]);
            $value = self::column($parts[2]);
            $next = $lines[$i + 1] ?? '';
            $indent = mb_strlen($next) - mb_strlen(ltrim($next));
            $more = self::column(ltrim($next));
            // a line starting with a label (`Mérőóra:`) is the next field; `A:17` (a door) is not
            if ($more !== '' && abs($indent - $column) <= 2 && preg_match('/^\p{L}[^:]{3,}:/u', $more) !== 1) {
                $value = $value === '' ? $more : "$value, $more";
            }

            return $value === '' ? null : $value;
        }

        return null;
    }

    /** A text up to where its column ends (two or more spaces), trimmed. */
    private static function column(string $text): string
    {
        return trim(preg_split('/\s{2,}/u', trim($text))[0] ?? '');
    }

    /**
     * `1 946`, `3.300`, `-20 380`, `1 466,34` as whole forints (a fraction rounded half to even);
     * null for a text that is no amount.
     */
    public static function forints(string $text): ?int
    {
        $text = preg_replace('/[\s\x{00A0}]/u', '', $text);
        if ($text === '') {
            return null;
        }
        if (str_contains($text, ',')) {
            $decimal = str_replace(',', '.', str_replace('.', '', $text));

            return is_numeric($decimal) ? (int) round((float) $decimal, 0, PHP_ROUND_HALF_EVEN) : null;
        }
        $whole = str_replace('.', '', $text);

        return preg_match('/^[+-]?\d+$/', $whole) === 1 ? (int) $whole : null;
    }

    /** `2026.11.05` or `2026-11-05` as a day. */
    public static function day(?string $text): ?Day
    {
        return $text === null ? null : Day::from(str_replace('.', '-', rtrim($text, '.')));
    }

    /** The first group of the first match, trimmed; null when it does not match or is empty. */
    public static function first(string $pattern, string $text): ?string
    {
        if (preg_match($pattern, $text, $match) !== 1 || !isset($match[1])) {
            return null;
        }
        $value = trim($match[1], " \t\n\r\0\x0B\u{00A0}");

        return $value === '' ? null : $value;
    }
}
