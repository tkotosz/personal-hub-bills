<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Parsing;

use App\Domain\BillKind;
use App\Domain\BillType;
use App\Domain\FoundNumber;
use App\Domain\Parsing\BillText;
use App\Domain\Parsing\HungarianBill;
use App\Domain\Parsing\Parsers;
use App\Tests\Support\MadeUpBills;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Each parser on its made-up bills: which bills it recognizes, the numbers with their kinds, the
 * place-of-use address, and every field it reads. The amounts' and dates' odd forms are
 * HungarianBill's.
 */
final class ParsersTest extends TestCase
{
    /** @return iterable<string, array{string, string, BillType}> */
    public static function providers(): iterable
    {
        yield 'electricity' => ['electricity', 'mvm-electricity', BillType::Electricity];
        yield 'gas' => ['gas', 'mvm-gas', BillType::Gas];
        yield 'water' => ['water', 'alfoldviz-water', BillType::Water];
        yield 'water, the old layout' => ['water (old layout)', 'alfoldviz-water', BillType::Water];
        yield 'district heating' => ['heating', 'hvsz-heating', BillType::Heating];
    }

    #[DataProvider('providers')]
    public function testEachProvidersBillIsReadInFull(string $kind, string $parser, BillType $type): void
    {
        $text = self::text(MadeUpBills::make($kind, [
            'place of use id' => 'HU 000 111',
            'meter' => 'POD-222',
            'customer' => 'C-333',
            'contract account' => '4444 5555',
            'place of use address' => '6720 Sampletown, Example u. 12. 2/5',
            'billed to' => '9999 Elsewhere, Billing utca 1.',
            'number' => 'MU-2026/77',
            'issued' => '2026-11-13',
            'due' => '2026-11-30',
            'period' => '2026-10-09 - 2026-11-08',
            'total' => '12701',
            'to pay' => '11000',
        ]));

        $found = new Parsers()->find($text);
        self::assertNotNull($found);
        self::assertSame($parser, $found->name());
        $identified = $found->identify($text);
        self::assertSame($type, $identified->type);
        self::assertSame('6720 Sampletown, Example u. 12. 2/5', $identified->placeAddress);
        self::assertSame(
            ['PLACE_OF_USE HU000111', 'METER POD-222', 'CONTRACT_ACCOUNT 44445555', 'CUSTOMER C-333'],
            array_map(static fn (FoundNumber $n): string => "{$n->kind->value} $n->value", $identified->numbers),
        );
        $fields = $found->read($text);
        self::assertSame($type, $fields->type);
        self::assertSame('MU-2026/77', $fields->number);
        self::assertSame('2026-11-13', $fields->issuedOn?->asString());
        self::assertSame('2026-11-30', $fields->dueOn?->asString());
        self::assertSame('2026-10-09 – 2026-11-08', $fields->period?->asString());
        self::assertSame(12701, $fields->total);
        self::assertSame($kind === 'heating' ? null : 11000, $fields->amountToPay);
        self::assertSame(BillKind::Regular, $fields->kind);
    }

    public function testAStreetOnTheNextLineIsPartOfThePlaceOfUseAddress(): void
    {
        $text = self::text(MadeUpBills::make('gas', [
            'place of use address' => '6720 Sampletown',
            'place of use street' => 'Example utca 12. 2. em. 5.',
        ]));

        self::assertSame(
            '6720 Sampletown, Example utca 12. 2. em. 5.',
            new Parsers()->find($text)?->identify($text)->placeAddress,
        );
    }

    public function testTheOlderWaterLayoutsLabels(): void
    {
        $text = self::text(implode("\n", [
            'ALFÖLDVÍZ Regionális Víziközmű-szolgáltató Zrt.',
            '      Felhasználási hely-azonosító száma: 900111222',
            '      Felhasználási hely címe: 6720 Sampletown, Example u.',
            '      12. 2.em A:5. Hrsz:1234/5/A/5',
            '      Mérőóra: digitális',
            '          Vevő (fizető) azonosító száma: 100000999',
        ]));
        $found = new Parsers()->find($text)?->identify($text);
        self::assertNotNull($found);

        self::assertSame('6720 Sampletown, Example u., 12. 2.em A:5. Hrsz:1234/5/A/5', $found->placeAddress);
        self::assertSame(
            ['PLACE_OF_USE 900111222', 'CUSTOMER 100000999'],
            array_map(static fn (FoundNumber $n): string => "{$n->kind->value} $n->value", $found->numbers),
        );
    }

    public function testTheHeatingBillsAmountToPayIsInItsRawText(): void
    {
        $text = new BillText(MadeUpBills::make('heating', []), MadeUpBills::heatingRaw(-2500));

        self::assertSame(-2500, new Parsers()->find($text)?->read($text)->amountToPay);
    }

    public function testASettlementAndAPartialBill(): void
    {
        $settlement = self::text(MadeUpBills::make('gas', ['kind' => 'settlement']));
        $partial = self::text(MadeUpBills::make('electricity', ['kind' => 'partial', 'balance' => '-1200']));

        $gas = new Parsers()->find($settlement);
        $electricity = new Parsers()->find($partial);
        self::assertNotNull($gas);
        self::assertNotNull($electricity);

        self::assertSame(BillKind::Settlement, $gas->read($settlement)->kind);
        self::assertSame(BillKind::Partial, $electricity->read($partial)->kind);
        self::assertSame(-1200, $electricity->read($partial)->balance);
    }

    public function testNoParserKnowsAnUnknownProviderOrNoText(): void
    {
        self::assertNull(new Parsers()->find(self::text(MadeUpBills::make('unknown provider', []))));
        self::assertNull(new Parsers()->find(self::text("  \n\f ")));
    }

    public function testAnAmountAsBillsPrintIt(): void
    {
        self::assertSame(1946, HungarianBill::forints('1 946'));
        self::assertSame(3300, HungarianBill::forints('3.300'));
        self::assertSame(-20380, HungarianBill::forints('-20 380'));
        self::assertSame(1466, HungarianBill::forints('1 466,34'));
        self::assertSame(2, HungarianBill::forints('2,50'));
        self::assertSame(4, HungarianBill::forints("4\u{00A0}"));
        self::assertNull(HungarianBill::forints('n/a'));
        self::assertNull(HungarianBill::forints(''));
    }

    public function testADayAsBillsPrintIt(): void
    {
        self::assertSame('2026-11-05', HungarianBill::day('2026.11.05.')?->asString());
        self::assertSame('2026-11-05', HungarianBill::day('2026-11-05')?->asString());
        self::assertNull(HungarianBill::day('2026.02.30'));
    }

    public function testANumberWithoutADigitIsNoNumber(): void
    {
        self::assertSame([], HungarianBill::numbers('Felhasználási hely azonosító: LÁSD LENT'));
    }

    private static function text(string $layout): BillText
    {
        return new BillText($layout, $layout);
    }
}
