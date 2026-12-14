<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\Bill;
use App\Domain\BillFields;
use App\Domain\BillOrigin;
use App\Domain\BillState;
use App\Domain\BillType;
use App\Domain\Charge;
use App\Domain\Month;
use App\Domain\NotAllowed;
use App\Domain\Statement;
use App\Domain\StatementBill;
use App\Domain\StatementLine;
use App\Domain\StatementStatus;
use App\Domain\StatementTotals;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;

/** A statement's totals at their edges: what cannot be added up. */
final class StatementTotalsTest extends TestCase
{
    public function testLinesCountInTheTotal(): void
    {
        $line = StatementLine::from('Refund', -500);
        self::assertInstanceOf(StatementLine::class, $line);
        $totals = StatementTotals::of(self::statement([new StatementBill('b1', Charge::Total)], [$line]), [
            'b1' => self::bill('b1', 1000, null, 'HUF'),
        ]);

        self::assertInstanceOf(StatementTotals::class, $totals);
        self::assertSame(500, $totals->total);
        self::assertSame(-500, $totals->lines);
    }

    public function testABillWithoutTheChargedAmountCannotBeAddedUp(): void
    {
        $totals = StatementTotals::of(self::statement([new StatementBill('b1', Charge::AmountToPay)], []), [
            'b1' => self::bill('b1', 1000, null, 'HUF'),
        ]);

        self::assertInstanceOf(NotAllowed::class, $totals);
        self::assertSame('NO_AMOUNT', $totals->code);
    }

    public function testBillsInTwoCurrenciesCannotBeAddedUp(): void
    {
        $totals = StatementTotals::of(
            self::statement([new StatementBill('b1', Charge::Total), new StatementBill('b2', Charge::Total)], []),
            ['b1' => self::bill('b1', 1000, 1000, 'HUF'), 'b2' => self::bill('b2', 10, 10, 'EUR')],
        );

        self::assertInstanceOf(NotAllowed::class, $totals);
        self::assertSame('MIXED_CURRENCIES', $totals->code);
    }

    public function testABillGoneCannotBeAddedUp(): void
    {
        $totals = StatementTotals::of(self::statement([new StatementBill('b1', Charge::Total)], []), []);

        self::assertInstanceOf(NotAllowed::class, $totals);
        self::assertSame('BILL_MISSING', $totals->code);
    }

    /**
     * @param list<StatementBill> $bills
     * @param list<StatementLine> $lines
     */
    private static function statement(array $bills, array $lines): Statement
    {
        $month = Month::from('2026-11');
        self::assertNotNull($month);

        return new Statement(
            's1',
            'p1',
            $month,
            StatementStatus::Draft,
            $bills,
            $lines,
            null,
            new DateTimeImmutable(),
            null,
            null,
            null,
            null,
        );
    }

    /** @param non-empty-string $id */
    private static function bill(string $id, ?int $total, ?int $toPay, string $currency): Bill
    {
        $now = new DateTimeImmutable();

        return new Bill(
            $id,
            BillOrigin::Manual,
            BillState::Parsed,
            'p1',
            new BillFields(type: BillType::Water, total: $total, amountToPay: $toPay, currency: $currency),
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
}
