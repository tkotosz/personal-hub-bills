<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Domain\Address;
use App\Domain\Bill;
use App\Domain\BillFields;
use App\Domain\BillKind;
use App\Domain\BillOrigin;
use App\Domain\BillQuery;
use App\Domain\BillState;
use App\Domain\BillType;
use App\Domain\Charge;
use App\Domain\Day;
use App\Domain\Document;
use App\Domain\FoundNumber;
use App\Domain\Frequency;
use App\Domain\HandledOutside;
use App\Domain\KnownIdentifier;
use App\Domain\Month;
use App\Domain\NumberKind;
use App\Domain\Period;
use App\Domain\PersonalIdentifier;
use App\Domain\Property;
use App\Domain\PropertyName;
use App\Domain\RecurringAmount;
use App\Domain\RecurringBill;
use App\Domain\ShareLink;
use App\Domain\Statement;
use App\Domain\StatementBill;
use App\Domain\StatementLine;
use App\Domain\StatementQuery;
use App\Domain\StatementStatus;
use App\Infrastructure\InMemory\InMemoryBills;
use App\Infrastructure\InMemory\InMemoryData;
use App\Infrastructure\InMemory\InMemoryEvents;
use App\Infrastructure\InMemory\InMemoryPersonalIdentifiers;
use App\Infrastructure\InMemory\InMemoryProperties;
use App\Infrastructure\InMemory\InMemoryRecurringBills;
use App\Infrastructure\InMemory\InMemoryStatements;
use App\Infrastructure\InMemory\InMemoryTransaction;
use App\Infrastructure\Postgres\Connection;
use App\Infrastructure\Postgres\Database;
use App\Infrastructure\Postgres\PostgresBills;
use App\Infrastructure\Postgres\PostgresPersonalIdentifiers;
use App\Infrastructure\Postgres\PostgresProperties;
use App\Infrastructure\Postgres\PostgresRecurringBills;
use App\Infrastructure\Postgres\PostgresStatements;
use App\Infrastructure\Postgres\PostgresTransaction;
use Closure;
use LogicException;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Safe\DateTimeImmutable;
use Turnout\Database\Migrations;

/**
 * A contract test: the same cases for the in-memory stores the application tests use and the
 * PostgreSQL ones the service runs on, the rules the database enforces included. PostgreSQL runs
 * when `TEST_DATABASE_URL` is set (`make test` sets it to the service's own database): each case
 * in a schema of its own, dropped after it.
 */
final class StoresTest extends TestCase
{
    private const string A = '01a27107-0000-7000-8000-00000000000a';
    private const string B = '01a27107-0000-7000-8000-00000000000b';
    private const string BILL1 = '01a27107-0000-7000-8000-000000000b01';
    private const string BILL2 = '01a27107-0000-7000-8000-000000000b02';
    private const string BILL3 = '01a27107-0000-7000-8000-000000000b03';
    private const string RECURRING = '01a27107-0000-7000-8000-000000000c01';
    private const string S1 = '01a27107-0000-7000-8000-000000000d01';
    private const string S2 = '01a27107-0000-7000-8000-000000000d02';

    private static ?PDO $pdo = null;

    /** @return iterable<string, array{Closure(): Stores}> */
    public static function adapters(): iterable
    {
        yield 'in memory' => [static function (): Stores {
            $data = new InMemoryData();

            return new Stores(
                new InMemoryProperties($data),
                new InMemoryBills($data),
                new InMemoryRecurringBills($data),
                new InMemoryStatements($data),
                new InMemoryTransaction($data, new InMemoryEvents()),
                new InMemoryPersonalIdentifiers($data),
            );
        }];
        yield 'PostgreSQL' => [static fn (): Stores => self::postgres()];
    }

    protected function tearDown(): void
    {
        if (self::$pdo !== null) {
            self::$pdo->exec('DROP SCHEMA IF EXISTS contract_test CASCADE');
            self::$pdo = null;
        }
    }

    /** @param Closure(): Stores $adapter */
    #[DataProvider('adapters')]
    public function testAPropertyIsKeptAsItWas(Closure $adapter): void
    {
        $stores = $adapter();
        $home = self::property(self::B, 'Home', null);
        $flat = self::property(self::A, 'Flat A', '2/5');

        $stores->properties->save($home);
        $stores->properties->save($flat);
        $stores->properties->save($flat->archived(new DateTimeImmutable('2026-12-14T10:00:00.123456Z')));

        self::assertEquals($home, $stores->properties->get(self::B));
        self::assertEquals(
            ['Flat A', 'Home'],
            array_map(static fn (Property $p): string => $p->name->asString(), $stores->properties->all()),
        );
        self::assertEquals(
            new DateTimeImmutable('2026-12-14T10:00:00.123456Z'),
            $stores->properties->get(self::A)?->archivedAt,
        );
        self::assertNull($stores->properties->get('no-uuid'));
    }

    /** @param Closure(): Stores $adapter */
    #[DataProvider('adapters')]
    public function testANameIsOnePropertysCaseIgnored(Closure $adapter): void
    {
        $stores = $adapter();
        $stores->properties->save(self::property(self::A, 'Flat A', null));

        $this->expectException(RuntimeException::class);
        $stores->properties->save(self::property(self::B, 'FLAT A', null));
    }

    /** @param Closure(): Stores $adapter */
    #[DataProvider('adapters')]
    public function testIdentifiersAreLearnedOnceAndKeptForEachProperty(Closure $adapter): void
    {
        $stores = $adapter();
        $stores->properties->save(self::property(self::A, 'Flat A', null));
        $stores->properties->save(self::property(self::B, 'Flat B', null));
        $at = new DateTimeImmutable('2026-12-14');

        $stores->properties->learn(
            self::A,
            [self::number(NumberKind::PlaceOfUse, 'P-1'), self::number(NumberKind::Meter, 'M-1')],
            $at,
        );
        $stores->properties->learn(self::A, [self::number(NumberKind::PlaceOfUse, 'P-1')], $at);
        $stores->properties->learn(self::B, [self::number(NumberKind::PlaceOfUse, 'P-1')], $at);

        $known = $stores->properties->identifiers();
        usort(
            $known,
            static fn (KnownIdentifier $x, KnownIdentifier $y): int
                => [$x->value, $x->propertyId] <=> [$y->value, $y->propertyId],
        );
        self::assertEquals([
            new KnownIdentifier('M-1', NumberKind::Meter, self::A),
            new KnownIdentifier('P-1', NumberKind::PlaceOfUse, self::A),
            new KnownIdentifier('P-1', NumberKind::PlaceOfUse, self::B),
        ], $known);
    }

    /** @param Closure(): Stores $adapter */
    #[DataProvider('adapters')]
    public function testAnIdentifierIsForgottenForOnePropertyOnly(Closure $adapter): void
    {
        $stores = $adapter();
        $stores->properties->save(self::property(self::A, 'Flat A', null));
        $stores->properties->save(self::property(self::B, 'Flat B', null));
        $at = new DateTimeImmutable('2026-12-14');
        $stores->properties->learn(self::A, [self::number(NumberKind::PlaceOfUse, 'P-1')], $at);
        $stores->properties->learn(self::B, [self::number(NumberKind::PlaceOfUse, 'P-1')], $at);

        self::assertTrue($stores->properties->forget(self::A, 'P-1'));
        self::assertFalse($stores->properties->forget(self::A, 'P-1'));
        self::assertFalse($stores->properties->forget('no-uuid', 'P-1'));
        self::assertEquals(
            [new KnownIdentifier('P-1', NumberKind::PlaceOfUse, self::B)],
            $stores->properties->identifiers(),
        );
    }

    /** @param Closure(): Stores $adapter */
    #[DataProvider('adapters')]
    public function testABillIsKeptAsItWas(Closure $adapter): void
    {
        $stores = self::withProperties($adapter());
        $bill = self::bill(self::BILL1, self::A, 'sha-1', '2026-10-01', BillType::Water);
        $unassigned = new Bill(
            self::BILL2,
            BillOrigin::Imported,
            BillState::Unassigned,
            null,
            new BillFields(),
            [],
            null,
            null,
            'No property found for it',
            null,
            null,
            null,
            null,
            [],
            new DateTimeImmutable('2026-12-14T10:00:00.5Z'),
            new DateTimeImmutable('2026-12-14T10:00:00.5Z'),
        );

        $stores->bills->save($bill);
        $stores->bills->save($unassigned);

        self::assertEquals($bill, $stores->bills->get(self::BILL1));
        self::assertEquals($unassigned, $stores->bills->get(self::BILL2));
        self::assertEquals($bill, $stores->bills->withHash('sha-1'));
        self::assertNull($stores->bills->withHash('sha-9'));
        self::assertEquals($bill, $stores->bills->withNumber('alföldvíz', 'MU-1'));
        self::assertNull($stores->bills->withNumber('MVM Next', 'MU-1'));
        self::assertNull($stores->bills->withNumber('Alföldvíz', 'MU-2'));
        self::assertSame(
            [self::BILL2, self::BILL1],
            array_keys($stores->bills->some([self::BILL2, self::BILL1, 'nope'])),
        );
        self::assertNull($stores->bills->get('nope'));
        $stores->bills->delete(self::BILL2);
        self::assertNull($stores->bills->get(self::BILL2));
        self::assertCount(1, $stores->bills->all());
    }

    /** @param Closure(): Stores $adapter */
    #[DataProvider('adapters')]
    public function testADocumentIsOneBillsOnly(Closure $adapter): void
    {
        $stores = self::withProperties($adapter());
        $stores->bills->save(self::bill(self::BILL1, self::A, 'sha-1', '2026-10-01', BillType::Water));

        $this->expectException(RuntimeException::class);
        $stores->bills->save(self::bill(self::BILL2, self::A, 'sha-1', '2026-11-01', BillType::Water));
    }

    /** @param Closure(): Stores $adapter */
    #[DataProvider('adapters')]
    public function testBillsAreFoundByTheirFilters(Closure $adapter): void
    {
        $stores = self::withProperties($adapter());
        $stores->bills->save(self::bill(self::BILL1, self::A, 'sha-1', '2026-10-01', BillType::Water));
        $stores->bills->save(self::bill(self::BILL2, self::A, 'sha-2', '2026-11-01', BillType::Electricity));
        $stores->bills->save(self::bill(self::BILL3, self::B, 'sha-3', '2026-12-01', BillType::Water));
        $stores->statements->save(self::statement(self::S1, self::A, '2026-11', StatementStatus::Draft, [self::BILL1]));
        $ids = static fn (BillQuery $q, int $first = 10, int $offset = 0): array => array_map(
            static fn (Bill $b): string => $b->id,
            $stores->bills->find($q, $first, $offset)->bills,
        );

        self::assertSame([self::BILL3, self::BILL2, self::BILL1], $ids(new BillQuery()));
        self::assertSame([self::BILL2, self::BILL1], $ids(new BillQuery(propertyId: self::A)));
        self::assertSame([self::BILL3, self::BILL1], $ids(new BillQuery(type: BillType::Water)));
        self::assertSame([self::BILL3, self::BILL1], $ids(new BillQuery(provider: 'alföldvíz')));
        self::assertSame(
            [self::BILL2],
            $ids(new BillQuery(periodFrom: self::day('2026-11-15'), periodTo: self::day('2026-11-20'))),
        );
        self::assertSame([self::BILL3, self::BILL2], $ids(new BillQuery(inStatement: false)));
        $handled = HandledOutside::from('passed on before the hub', new DateTimeImmutable('2026-12-14T10:00:00Z'));
        self::assertInstanceOf(HandledOutside::class, $handled);
        $marked = $stores->bills->get(self::BILL2)?->handledOutside($handled);
        self::assertNotNull($marked);
        $stores->bills->save($marked);
        self::assertEquals($marked, $stores->bills->get(self::BILL2));
        self::assertSame([self::BILL3], $ids(new BillQuery(inStatement: false)));
        self::assertSame(3, $stores->bills->find(new BillQuery(), 10, 0)->totalCount);
        self::assertSame([self::BILL1], $ids(new BillQuery(inStatement: true)));
        self::assertSame([], $ids(new BillQuery(state: BillState::Unreadable)));
        self::assertSame([self::BILL2], $ids(new BillQuery(), 1, 1));
        $page = $stores->bills->find(new BillQuery(), 2, 0);
        self::assertTrue($page->hasNextPage);
        self::assertSame(3, $page->totalCount);
        self::assertFalse($stores->bills->find(new BillQuery(), 2, 1)->hasNextPage);
    }

    /** @param Closure(): Stores $adapter */
    #[DataProvider('adapters')]
    public function testARecurringBillAndItsMonthsAreKept(Closure $adapter): void
    {
        $stores = self::withProperties($adapter());
        $recurring = new RecurringBill(
            self::RECURRING,
            self::A,
            'rent',
            BillType::Rent,
            [new RecurringAmount(self::month('2026-10'), 150000), new RecurringAmount(self::month('2027-01'), 160000)],
            self::month('2026-10'),
            self::month('2027-06'),
            'HUF',
            new DateTimeImmutable('2026-12-14T10:00:00Z'),
        );

        $stores->recurring->save($recurring);
        $stores->recurring->made(self::RECURRING, self::month('2026-11'));
        $stores->recurring->made(self::RECURRING, self::month('2026-10'));

        self::assertEquals($recurring, $stores->recurring->get(self::RECURRING));
        self::assertEquals([$recurring], $stores->recurring->all(self::A));
        self::assertSame([], $stores->recurring->all(self::B));
        $months = $stores->recurring->madeMonths(self::RECURRING);
        sort($months);
        self::assertSame(['2026-10', '2026-11'], $months);
        $this->expectException(RuntimeException::class);
        $stores->recurring->made(self::RECURRING, self::month('2026-10'));
    }

    /** @param Closure(): Stores $adapter */
    #[DataProvider('adapters')]
    public function testAPersonalBillIsKeptAsItWasAndFoundByItsFilter(Closure $adapter): void
    {
        $stores = self::withProperties($adapter());
        $at = new DateTimeImmutable('2026-12-14T10:00:00Z');
        $personal = self::bill(self::BILL2, self::A, 'sha-2', '2026-11-01', BillType::Phone)->keptPersonal($at);
        $stores->bills->save(self::bill(self::BILL1, self::A, 'sha-1', '2026-10-01', BillType::Water));
        $stores->bills->save($personal);
        $ids = static fn (BillQuery $q): array => array_map(
            static fn (Bill $b): string => $b->id,
            $stores->bills->find($q, 10, 0)->bills,
        );

        self::assertEquals($personal, $stores->bills->get(self::BILL2));
        self::assertTrue($stores->bills->get(self::BILL2)?->personal);
        self::assertSame([self::BILL2], $ids(new BillQuery(personal: true)));
        self::assertSame([self::BILL1], $ids(new BillQuery(personal: false)));
        self::assertSame([], $ids(new BillQuery(propertyId: self::A, personal: true)));
        self::assertSame([self::BILL1], $ids(new BillQuery(inStatement: false)));
    }

    /** @param Closure(): Stores $adapter */
    #[DataProvider('adapters')]
    public function testPersonalNumbersAreLearnedOnceAndForgotten(Closure $adapter): void
    {
        $stores = $adapter();
        $at = new DateTimeImmutable('2026-12-14T10:00:00Z');
        $customer = FoundNumber::from(NumberKind::Customer, 'C-2');
        $payer = FoundNumber::from(NumberKind::Payer, 'P-1');
        self::assertNotNull($customer);
        self::assertNotNull($payer);

        $stores->personal->learn([$customer, $payer], $at);
        $stores->personal->learn([$customer], $at);

        self::assertEquals(
            [new PersonalIdentifier('C-2', NumberKind::Customer), new PersonalIdentifier('P-1', NumberKind::Payer)],
            $stores->personal->all(),
        );
        self::assertTrue($stores->personal->forget('C-2'));
        self::assertFalse($stores->personal->forget('C-2'));
        self::assertEquals([new PersonalIdentifier('P-1', NumberKind::Payer)], $stores->personal->all());
    }

    /** @param Closure(): Stores $adapter */
    #[DataProvider('adapters')]
    public function testARecurringBillOfTheOwnersOwnOnASchedule(Closure $adapter): void
    {
        $stores = self::withProperties($adapter());
        $recurring = new RecurringBill(
            self::RECURRING,
            null,
            'home insurance',
            BillType::Insurance,
            [new RecurringAmount(self::month('2026-02'), 60000)],
            self::month('2026-02'),
            null,
            'HUF',
            new DateTimeImmutable('2026-12-14T10:00:00Z'),
            Frequency::Yearly,
        );

        $stores->recurring->save($recurring);

        self::assertEquals($recurring, $stores->recurring->get(self::RECURRING));
        self::assertEquals([$recurring], $stores->recurring->all());
        self::assertSame([], $stores->recurring->all(self::A));
    }

    /** @param Closure(): Stores $adapter */
    #[DataProvider('adapters')]
    public function testAStatementIsKeptAsItWas(Closure $adapter): void
    {
        $stores = self::withBills($adapter());
        $line = StatementLine::from('Repair, half', 5000);
        self::assertInstanceOf(StatementLine::class, $line);
        $statement = new Statement(
            self::S1,
            self::A,
            self::month('2026-11'),
            StatementStatus::Sent,
            [new StatementBill(self::BILL2, Charge::Total), new StatementBill(self::BILL1, Charge::AmountToPay)],
            [$line],
            'November',
            new DateTimeImmutable('2026-12-01T10:00:00Z'),
            new DateTimeImmutable('2026-12-02T10:00:00Z'),
            null,
            null,
            new ShareLink(
                'https://share.example/t',
                'z1',
                'bills/statements/a/2026-11.zip',
                new DateTimeImmutable('2027-01-01T10:00:00Z'),
            ),
        );

        $stores->statements->save($statement);

        self::assertEquals($statement, $stores->statements->get(self::S1));
        self::assertEquals($statement, $stores->statements->activeFor(self::A, self::month('2026-11')));
        self::assertNull($stores->statements->activeFor(self::A, self::month('2026-12')));
        self::assertEquals(
            [self::BILL2 => $statement, self::BILL1 => $statement],
            self::sorted($stores->statements->holding([self::BILL1, self::BILL2, self::BILL3])),
        );
        self::assertEquals(
            [$statement],
            $stores->statements->find(new StatementQuery(self::A, StatementStatus::Sent), 10, 0)->statements,
        );
        self::assertSame([], $stores->statements->find(new StatementQuery(self::B), 10, 0)->statements);
        self::assertSame(1, $stores->statements->find(new StatementQuery(), 10, 0)->totalCount);
        $stores->statements->delete(self::S1);
        self::assertNull($stores->statements->get(self::S1));
    }

    /** @param Closure(): Stores $adapter */
    #[DataProvider('adapters')]
    public function testABillIsInOneActiveStatementOnly(Closure $adapter): void
    {
        $stores = self::withBills($adapter());
        $stores->statements->save(self::statement(self::S1, self::A, '2026-11', StatementStatus::Sent, [self::BILL1]));

        try {
            $stores->statements->save(
                self::statement(self::S2, self::A, '2026-12', StatementStatus::Draft, [self::BILL1]),
            );
            self::fail('A bill went into two statements');
        } catch (RuntimeException) {
        }
        $stores->statements->save(self::statement(self::S1, self::A, '2026-11', StatementStatus::Void, [self::BILL1]));
        $stores->statements->save(self::statement(self::S2, self::A, '2026-11', StatementStatus::Draft, [self::BILL1]));

        self::assertSame([self::BILL1], array_keys($stores->statements->holding([self::BILL1])));
        self::assertSame(self::S2, $stores->statements->holding([self::BILL1])[self::BILL1]->id);
        self::assertSame(StatementStatus::Void, $stores->statements->get(self::S1)?->status);
        self::assertSame([self::BILL1], $stores->statements->get(self::S1)->billIds());
    }

    /** @param Closure(): Stores $adapter */
    #[DataProvider('adapters')]
    public function testAPropertyHasOneActiveStatementAMonth(Closure $adapter): void
    {
        $stores = self::withBills($adapter());
        $stores->statements->save(self::statement(self::S1, self::A, '2026-11', StatementStatus::Draft, [self::BILL1]));

        $this->expectException(RuntimeException::class);
        $stores->statements->save(self::statement(self::S2, self::A, '2026-11', StatementStatus::Draft, [self::BILL2]));
    }

    /** @param Closure(): Stores $adapter */
    #[DataProvider('adapters')]
    public function testABillInAnActiveStatementIsNotDeleted(Closure $adapter): void
    {
        $stores = self::withBills($adapter());
        $stores->statements->save(self::statement(self::S1, self::A, '2026-11', StatementStatus::Draft, [self::BILL1]));

        $this->expectException(RuntimeException::class);
        $stores->bills->delete(self::BILL1);
    }

    /** @param Closure(): Stores $adapter */
    #[DataProvider('adapters')]
    public function testABillDeletedLeavesTheVoidStatementThatHeldIt(Closure $adapter): void
    {
        $stores = self::withBills($adapter());
        $void = self::statement(self::S1, self::A, '2026-11', StatementStatus::Void, [self::BILL1, self::BILL2]);
        $stores->statements->save($void);

        $stores->bills->delete(self::BILL1);

        self::assertNull($stores->bills->get(self::BILL1));
        self::assertSame([self::BILL2], $stores->statements->get(self::S1)?->billIds());
    }

    /** @param Closure(): Stores $adapter */
    #[DataProvider('adapters')]
    public function testWorkThatFailsLeavesNothing(Closure $adapter): void
    {
        $stores = self::withProperties($adapter());

        try {
            $stores->transaction->run(static function () use ($stores): void {
                $stores->bills->save(self::bill(self::BILL1, self::A, 'sha-1', '2026-10-01', BillType::Water));
                throw new RuntimeException('Something broke');
            });
        } catch (RuntimeException) {
        }

        self::assertNull($stores->bills->get(self::BILL1));
        self::assertSame(0, $stores->transaction->run(static fn (): int => count($stores->bills->all())));
    }

    private static function withProperties(Stores $stores): Stores
    {
        $stores->properties->save(self::property(self::A, 'Flat A', '2/5'));
        $stores->properties->save(self::property(self::B, 'Flat B', '3/1'));

        return $stores;
    }

    private static function withBills(Stores $stores): Stores
    {
        self::withProperties($stores);
        $stores->bills->save(self::bill(self::BILL1, self::A, 'sha-1', '2026-10-01', BillType::Water));
        $stores->bills->save(self::bill(self::BILL2, self::A, 'sha-2', '2026-11-01', BillType::Electricity));
        $stores->bills->save(self::bill(self::BILL3, self::A, 'sha-3', '2026-12-01', BillType::Water));

        return $stores;
    }

    /**
     * @param non-empty-string $id
     * @param list<non-empty-string> $bills
     */
    private static function statement(
        string $id,
        string $property,
        string $month,
        StatementStatus $status,
        array $bills,
    ): Statement {
        return new Statement(
            $id,
            $property,
            self::month($month),
            $status,
            array_map(static fn (string $b): StatementBill => new StatementBill($b, Charge::AmountToPay), $bills),
            [],
            null,
            new DateTimeImmutable('2026-12-01T10:00:00Z'),
            null,
            null,
            null,
            null,
        );
    }

    /** @param non-empty-string $id */
    private static function bill(string $id, string $property, string $sha256, string $from, BillType $type): Bill
    {
        $start = self::day($from);
        $period = Period::from($start, $start->month()->lastDay());
        $at = new DateTimeImmutable('2026-12-14T10:00:00.25Z');

        return new Bill(
            $id,
            BillOrigin::Imported,
            BillState::Parsed,
            $property,
            new BillFields(
                provider: $type === BillType::Water ? 'Alföldvíz' : 'MVM Next',
                type: $type,
                number: 'MU-1',
                issuedOn: self::day('2026-11-13'),
                period: $period,
                dueOn: self::day('2026-11-30'),
                kind: BillKind::Settlement,
                total: 12000,
                amountToPay: 11000,
                balance: -1000,
            ),
            [self::number(NumberKind::PlaceOfUse, 'P-1'), self::number(NumberKind::Customer, 'C-1')],
            '6720 Sampletown, Example u. 12. 2/5',
            new Document("file-$id", "bills/$property/$id.pdf", $sha256, 'application/pdf'),
            null,
            'alfoldviz-water 1',
            null,
            null,
            null,
            ['amountToPay'],
            $at,
            $at,
        );
    }

    /** @param non-empty-string $id */
    private static function property(string $id, string $name, ?string $floorDoor): Property
    {
        $propertyName = PropertyName::from($name);
        $address = Address::from('6720', 'Sampletown', 'Example utca', '12', $floorDoor);
        if (!$propertyName instanceof PropertyName || !$address instanceof Address) {
            throw new LogicException("$name is not a property");
        }

        return new Property($id, $propertyName, $address, new DateTimeImmutable('2026-12-14T09:00:00.000001Z'), null);
    }

    private static function number(NumberKind $kind, string $value): FoundNumber
    {
        return FoundNumber::from($kind, $value) ?? throw new LogicException("$value is no number");
    }

    private static function day(string $text): Day
    {
        return Day::from($text) ?? throw new LogicException("$text is no day");
    }

    private static function month(string $text): Month
    {
        return Month::from($text) ?? throw new LogicException("$text is no month");
    }

    /**
     * @param array<string, Statement> $byBill
     * @return array<string, Statement>
     */
    private static function sorted(array $byBill): array
    {
        krsort($byBill);

        return $byBill;
    }

    private static function postgres(): Stores
    {
        $url = getenv('TEST_DATABASE_URL');
        if (!is_string($url) || $url === '') {
            self::markTestSkipped('No PostgreSQL: set TEST_DATABASE_URL');
        }
        self::$pdo = Connection::fromUrl($url);
        self::$pdo->exec(
            'DROP SCHEMA IF EXISTS contract_test CASCADE; CREATE SCHEMA contract_test; '
            . 'SET search_path TO contract_test',
        );
        new Migrations(self::$pdo, dirname(__DIR__, 2) . '/migrations')->run();
        $database = new Database(self::$pdo);

        return new Stores(
            new PostgresProperties($database),
            new PostgresBills($database),
            new PostgresRecurringBills($database),
            new PostgresStatements($database),
            new PostgresTransaction($database),
            new PostgresPersonalIdentifiers($database),
        );
    }
}
