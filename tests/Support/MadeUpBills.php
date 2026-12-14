<?php

declare(strict_types=1);

namespace App\Tests\Support;

use InvalidArgumentException;

/**
 * Made-up utility bills, as `pdftotext -layout` prints the providers' bills: the labels the
 * parsers look for, with invented numbers, identifiers, addresses and amounts. No real bill is in
 * the tests.
 *
 * A bill is made from its kind (`electricity`, `gas`, `water`, `water (old layout)`, `heating`,
 * `unknown provider`) and the fields given, by the names the features use (`place of use id`,
 * `meter`, `customer`, `contract account`, `place of use address` (and `place of use street`, for
 * the layouts that print the street on the next line, in the label's column), `billed to`, `number`,
 * `issued`, `period`, `due`, `total`, `to pay`, `balance`, `kind`); a field left out has a default
 * or is not printed.
 */
final class MadeUpBills
{
    /** @param array<string, string> $fields */
    public static function make(string $kind, array $fields): string
    {
        $f = static fn (string $name, string $default = ''): string => $fields[$name] ?? $default;
        $period = explode(' - ', $f('period', '2026-10-09 - 2026-11-08'));
        $lines = [...self::header($kind), ...self::numbers($fields)];
        $lines[] = 'Számla sorszáma: ' . $f('number', 'MU-0001') . '            ' . self::kindWords($f('kind'));
        $lines[] = 'Számla kelte: ' . self::dotted($f('issued', '2026-11-13')) . '          Fizetési határidő: '
            . self::dotted($f('due', '2026-11-30'));
        $lines[] = 'Számlázási cím: ' . $f('billed to', '9999 Elsewhere, Billing utca 1.');
        if ($f('place of use address') !== '') {
            $lines[] = '      Felhasználási hely címe: ' . $f('place of use address') . '        Mérőóra: digitális';
        }
        if ($f('place of use street') !== '') {
            $lines[] = '      ' . $f('place of use street');
        }
        $lines[] = ($kind === 'water' || $kind === 'heating' ? 'Elszámolt időszak: ' : 'Elszámolási időszak: ')
            . self::dotted($period[0]) . ' - ' . self::dotted($period[1] ?? $period[0]);
        $total = (int) $f('total', '10000');
        $toPay = $f('to pay') === '' ? $total : (int) $f('to pay');
        $lines = [...$lines, ...self::amounts($kind, $total, $toPay)];
        if ($f('balance') !== '') {
            $lines[] = 'A folyószámla egyenlege a számla kibocsátásakor: ' . self::ft((int) $f('balance')) . ' Ft';
        }

        return implode("\n", $lines) . "\n";
    }

    /** A bill's text as `pdftotext -raw` prints it: the heating bill's amount to pay, its words joined. */
    public static function heatingRaw(int $toPay): string
    {
        return "Távhő\nFizetendőösszeg: " . self::ft($toPay) . "\n";
    }

    /** @return list<string> */
    private static function header(string $kind): array
    {
        return match ($kind) {
            'electricity' => ['MVM Next Energiakereskedelmi Zrt.            Villamos energia számla'],
            'gas' => ['MVM Next Energiakereskedelmi Zrt.            Földgáz számla'],
            'water', 'water (old layout)' => ['ALFÖLDVÍZ Regionális Víziközmű-szolgáltató Zrt.'],
            'heating' => ['Távhő- és melegvíz-szolgáltatás          közvetített víziközmű-szolgáltatás'],
            'unknown provider' => ['Example Telecom Ltd.            Monthly invoice'],
            default => throw new InvalidArgumentException("No made-up bill of kind $kind"),
        };
    }

    /**
     * @param array<string, string> $fields
     * @return list<string>
     */
    private static function numbers(array $fields): array
    {
        $labels = [
            'place of use id' => 'Felhasználási hely azonosító',
            'meter' => 'POD azonosító',
            'customer' => 'Ügyfél azonosító',
            'contract account' => 'Szerződéses folyószámla',
            'payer' => 'Fizető azonosító',
        ];
        $lines = [];
        foreach ($labels as $name => $label) {
            if (($fields[$name] ?? '') !== '') {
                $lines[] = "$label: {$fields[$name]}";
            }
        }

        return $lines;
    }

    /** @return list<string> */
    private static function amounts(string $kind, int $total, int $toPay): array
    {
        $net = (int) round($total / 1.27);

        return match ($kind) {
            'heating' => [sprintf('Bruttó számlaérték összesen* (Ft)        %s,00', self::ft($total))],
            'water (old layout)' => [
                sprintf('Számla összesen:          %s          %s', self::ft($net), self::ft($total - $net)),
                'Fizetendő összeg:   ' . self::ft($toPay) . ' Ft',
            ],
            default => [
                sprintf(
                    'Számla összesen:          %s          %s          %s',
                    self::ft($net),
                    self::ft($total - $net),
                    self::ft($total),
                ),
                'Fizetendő összeg:   ' . self::ft($toPay) . ' Ft',
            ],
        };
    }

    private static function kindWords(string $kind): string
    {
        return match ($kind) {
            'settlement' => 'elszámoló számla',
            'partial' => '1. részszámla',
            default => '',
        };
    }

    private static function dotted(string $day): string
    {
        return str_replace('-', '.', $day) . '.';
    }

    private static function ft(int $amount): string
    {
        return number_format($amount, 0, '', ' ');
    }
}
