<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\BillType;
use App\Domain\Frequency;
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

    public function testAQuarterlyOrYearlyOneFallsInItsMonthsAndCoversThem(): void
    {
        $quarterly = self::recurring('2026-11', null, Frequency::Quarterly);

        self::assertSame(
            ['2026-11', '2027-02', '2027-05'],
            self::months($quarterly->monthsUntil(self::month('2027-07'))),
        );
        self::assertTrue($quarterly->fallsIn(self::month('2027-02')));
        self::assertFalse($quarterly->fallsIn(self::month('2027-03')));
        self::assertSame('2027-02-01 – 2027-04-30', $quarterly->periodOf(self::month('2027-02'))->asString());

        $yearly = self::recurring('2026-02', '2027-12', Frequency::Yearly);
        self::assertSame(['2026-02', '2027-02'], self::months($yearly->monthsUntil(self::month('2030-01'))));
        self::assertSame('2026-02-01 – 2027-01-31', $yearly->periodOf(self::month('2026-02'))->asString());
        self::assertTrue($yearly->runsIn(self::month('2027-12')));
        self::assertFalse($yearly->runsIn(self::month('2028-01')));
        self::assertFalse($yearly->runsIn(self::month('2026-01')));
    }

    public function testWithoutAPropertyItIsTheOwnersOwn(): void
    {
        self::assertFalse(self::recurring('2026-01', null)->isPersonal());
        self::assertTrue(self::recurring('2026-01', null, Frequency::Monthly, null)->isPersonal());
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

    private static function recurring(
        string $first,
        ?string $last,
        Frequency $frequency = Frequency::Monthly,
        ?string $propertyId = 'p1',
    ): RecurringBill {
        return new RecurringBill(
            'r1',
            $propertyId,
            'rent',
            BillType::Rent,
            [new RecurringAmount(self::month($first), 100)],
            self::month($first),
            $last === null ? null : self::month($last),
            'HUF',
            new DateTimeImmutable('2026-12-14'),
            $frequency,
        );
    }
}
