<?php

declare(strict_types=1);

namespace App\Domain\Parsing;

use App\Domain\BillFields;
use App\Domain\BillType;

/**
 * An Alföldvíz water bill. Its older layout prints only the net amount and the VAT on the
 * `Számla összesen` line: the gross total is their sum.
 */
final readonly class AlfoldvizWater implements Parser
{
    public function name(): string
    {
        return 'alfoldviz-water';
    }

    public function version(): int
    {
        return 1;
    }

    public function recognizes(BillText $text): bool
    {
        return str_contains(mb_strtoupper($text->layout), 'ALFÖLDVÍZ');
    }

    public function identify(BillText $text): Identification
    {
        return new Identification(
            'Alföldvíz',
            BillType::Water,
            HungarianBill::numbers($text->layout),
            HungarianBill::placeAddress($text->layout),
        );
    }

    public function read(BillText $text): BillFields
    {
        return new BillFields(
            provider: 'Alföldvíz',
            type: BillType::Water,
            number: HungarianBill::number($text->layout),
            issuedOn: HungarianBill::issuedOn($text->layout),
            period: HungarianBill::period($text->layout),
            dueOn: HungarianBill::dueOn($text->layout),
            kind: HungarianBill::kind($text->layout),
            total: self::gross($text->layout),
            amountToPay: HungarianBill::amountToPay($text->layout, $text->raw),
            balance: HungarianBill::balance($text->layout),
        );
    }

    /** The gross total: the last field of `Számla összesen`, or net + VAT when only those two are printed. */
    private static function gross(string $text): ?int
    {
        $fields = HungarianBill::totalLine($text);
        if (count($fields) === 2) {
            $net = HungarianBill::forints($fields[0]);
            $vat = HungarianBill::forints($fields[1]);

            return $net === null || $vat === null ? null : $net + $vat;
        }

        return $fields === [] ? null : HungarianBill::forints($fields[count($fields) - 1]);
    }
}
