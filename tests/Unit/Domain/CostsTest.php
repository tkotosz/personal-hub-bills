<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\Bill;
use App\Domain\BillFields;
use App\Domain\BillOrigin;
use App\Domain\BillState;
use App\Domain\BillType;
use App\Domain\CostGrouping;
use App\Domain\Costs;
use App\Domain\Day;
use App\Domain\Month;
use App\Domain\Period;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;

/** The edges of adding up costs the features leave out: bills not parsed, a total missing, the span's edges. */
final class CostsTest extends TestCase
{
    public function testABillThatIsNotParsedIsCountedApart(): void
    {
        $costs = Costs::of(
            [
                self::bill('a', BillState::Parsed, '2026-11-03', 1000, 900),
                self::bill('b', BillState::Unreadable, '2026-11-10', 500, null),
            ],
            self::month('2026-11'),
            self::month('2026-11'),
            CostGrouping::Month,
            [],
            2,
        );

        self::assertSame(1000, $costs->totals[0]->amount);
        self::assertSame(1, $costs->notCounted);
        self::assertSame(2, $costs->unassigned);
    }

    public function testABillWithNoTotalCountsItsAmountToPay(): void
    {
        $costs = Costs::of(
            [self::bill('a', BillState::Parsed, '2026-11-03', null, 700)],
            self::month('2026-11'),
            self::month('2026-11'),
            CostGrouping::Provider,
            [],
        );

        self::assertSame(700, $costs->totals[0]->amount);
        self::assertSame('Provider a', $costs->groups[0]->label);
        self::assertSame('provider a', $costs->groups[0]->key);
    }

    public function testOnlyBillsStartingInTheSpanCount(): void
    {
        $costs = Costs::of(
            [
                self::bill('a', BillState::Parsed, '2026-10-31', 100, 100),
                self::bill('b', BillState::Parsed, '2026-11-01', 200, 200),
                self::bill('c', BillState::Parsed, '2026-12-01', 400, 400),
            ],
            self::month('2026-11'),
            self::month('2026-11'),
            CostGrouping::Month,
            [],
        );

        self::assertSame(200, $costs->totals[0]->amount);
        self::assertCount(1, $costs->groups);
    }

    private static function bill(string $id, BillState $state, string $from, ?int $total, ?int $toPay): Bill
    {
        $start = Day::from($from);
        self::assertNotNull($start);
        $now = new DateTimeImmutable('2026-12-14');

        return new Bill(
            "bill-$id",
            BillOrigin::Manual,
            $state,
            'p1',
            new BillFields(
                provider: "Provider $id",
                type: BillType::Water,
                period: Period::from($start, $start),
                total: $total,
                amountToPay: $toPay,
            ),
            [],
            null,
            null,
            null,
            null,
            null,
            null,
            null,
            [],
            $now,
            $now,
        );
    }

    private static function month(string $text): Month
    {
        $month = Month::from($text);
        self::assertNotNull($month);

        return $month;
    }
}
