<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\BillType;
use App\Domain\Month;
use App\Domain\RecurringAmount;
use App\Domain\RecurringBill;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;

/** A recurring bill's months and amounts over time; the month arithmetic under them. */
final class RecurringBillTest extends TestCase
{
    public function testItsMonthsGoOverTheYearAndStopAtItsLastMonth(): void
    {
        $recurring = self::recurring('2026-11', null);

        self::assertSame(
            ['2026-11', '2026-12', '2027-01'],
            self::months($recurring->monthsUntil(self::month('2027-01'))),
        );
        self::assertSame(
            ['2026-11'],
            self::months($recurring->endingWith(self::month('2026-11'))->monthsUntil(self::month('2027-01'))),
        );
        self::assertSame([], self::months($recurring->monthsUntil(self::month('2026-10'))));
    }

    public function testAnAmountAppliesFromItsMonthOn(): void
    {
        $recurring = self::recurring('2026-01', null)
            ->withAmount(self::month('2026-07'), 120)
            ->withAmount(self::month('2026-04'), 110);

        self::assertSame(100, $recurring->amountFor(self::month('2026-03')));
        self::assertSame(110, $recurring->amountFor(self::month('2026-04')));
        self::assertSame(110, $recurring->amountFor(self::month('2026-06')));
        self::assertSame(120, $recurring->amountFor(self::month('2027-01')));
        self::assertSame(['2026-01', '2026-04', '2026-07'], array_map(
            static fn (RecurringAmount $a): string => $a->from->asString(),
            $recurring->amounts,
        ));
    }

    public function testAnAmountSetAgainForAMonthReplacesIt(): void
    {
        $recurring = self::recurring('2026-01', null)->withAmount(self::month('2026-01'), 105);

        self::assertCount(1, $recurring->amounts);
        self::assertSame(105, $recurring->amountFor(self::month('2026-01')));
    }

    public function testMonths(): void
    {
        self::assertNull(Month::from('2026-13'));
        self::assertNull(Month::from('2026-1'));
        self::assertSame('2027-02', self::month('2026-12')->plus(2)->asString());
        self::assertSame('2025-12', self::month('2026-01')->plus(-1)->asString());
        self::assertSame('2028-02-29', self::month('2028-02')->lastDay()->asString());
        self::assertSame('2026-02-28', self::month('2026-02')->lastDay()->asString());
    }

    private static function month(string $text): Month
    {
        $month = Month::from($text);
        self::assertNotNull($month);

        return $month;
    }

    /**
     * @param list<Month> $months
     * @return list<string>
     */
    private static function months(array $months): array
    {
        return array_map(static fn (Month $m): string => $m->asString(), $months);
    }

    private static function recurring(string $first, ?string $last): RecurringBill
    {
        return new RecurringBill(
            'r1',
            'p1',
            'rent',
            BillType::Rent,
            [new RecurringAmount(self::month($first), 100)],
            self::month($first),
            $last === null ? null : self::month($last),
            'HUF',
            new DateTimeImmutable('2026-12-14'),
        );
    }
}
