<?php

declare(strict_types=1);

namespace App\Domain\Parsing;

use App\Domain\BillFields;
use App\Domain\BillType;

/**
 * An MVM Next electricity bill: the period from a day to a day, a regular, partial or settlement bill, the
 * gross total last on the `Számla összesen` line, the amount to pay, the account's balance.
 */
final readonly class MvmElectricity implements Parser
{
    public function name(): string
    {
        return 'mvm-electricity';
    }

    public function version(): int
    {
        return 1;
    }

    public function recognizes(BillText $text): bool
    {
        return str_contains($text->layout, 'MVM')
            && mb_stripos($text->layout, 'villamos energia') !== false;
    }

    public function identify(BillText $text): Identification
    {
        return new Identification(
            'MVM Next',
            BillType::Electricity,
            HungarianBill::numbers($text->layout),
            HungarianBill::placeAddress($text->layout),
        );
    }

    public function read(BillText $text): BillFields
    {
        return new BillFields(
            provider: 'MVM Next',
            type: BillType::Electricity,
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

    /** The gross total: the last field of the `Számla összesen` line. */
    private static function gross(string $text): ?int
    {
        $fields = HungarianBill::totalLine($text);

        return $fields === [] ? null : HungarianBill::forints($fields[count($fields) - 1]);
    }
}
