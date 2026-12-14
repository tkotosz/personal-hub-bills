<?php

declare(strict_types=1);

namespace App\Domain\Parsing;

use App\Domain\BillFields;
use App\Domain\BillType;

/**
 * A district heating bill (HVSZ): the gross total with fillér on its own line, the amount to pay often only
 * in the raw text. It mentions water too (`közvetített víziközmű-szolgáltatás`): asked before the water parser.
 */
final readonly class HvszHeating implements Parser
{
    public function name(): string
    {
        return 'hvsz-heating';
    }

    public function version(): int
    {
        return 1;
    }

    public function recognizes(BillText $text): bool
    {
        return str_contains($text->layout, 'Távhő');
    }

    public function identify(BillText $text): Identification
    {
        return new Identification(
            'HVSZ',
            BillType::Heating,
            HungarianBill::numbers($text->layout),
            HungarianBill::placeAddress($text->layout),
        );
    }

    public function read(BillText $text): BillFields
    {
        return new BillFields(
            provider: 'HVSZ',
            type: BillType::Heating,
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

    /** The gross total: `Bruttó számlaérték összesen (Ft)`, with fillér. */
    private static function gross(string $text): ?int
    {
        $value = HungarianBill::first('/Bruttó számlaérték összesen\*? \(Ft\)\s+(-?[\d. ]*\d,\d{2})/u', $text);

        return $value === null ? null : HungarianBill::forints($value);
    }
}
