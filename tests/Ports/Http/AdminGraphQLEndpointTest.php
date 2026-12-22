<?php

declare(strict_types=1);

namespace App\Tests\Ports\Http;

use App\Application\CreateProperty\CreateProperty;
use App\Application\CreateProperty\Data\NewProperty;
use App\Application\ImportBills\Data\Imported;
use App\Application\ImportBills\ImportBills;
use App\Application\ListBills\Data\BillsQuery;
use App\Application\ListBills\ListBills;
use App\Application\MarkStatementSent\Data\Sending;
use App\Application\MarkStatementSent\Data\Sent;
use App\Application\MarkStatementSent\MarkStatementSent;
use App\Application\Shared\AddressInput;
use App\Application\Shared\StatementBillInput;
use App\Application\Shared\StatementLineInput;
use App\Application\UpdateStatement\Data\StatementChange;
use App\Application\UpdateStatement\UpdateStatement;
use App\Application\Views\BillList;
use App\Application\Views\BillView;
use App\Application\Views\PropertyView;
use App\Application\Views\StatementView;
use App\Domain\Address;
use App\Domain\Bill;
use App\Domain\BillFields;
use App\Domain\BillOrigin;
use App\Domain\BillState;
use App\Domain\BillType;
use App\Domain\Charge;
use App\Domain\Day;
use App\Domain\InvalidInput;
use App\Domain\Month;
use App\Domain\NotAllowed;
use App\Domain\Period;
use App\Domain\Property;
use App\Domain\PropertyName;
use App\Domain\Statement;
use App\Domain\StatementBill;
use App\Domain\StatementStatus;
use App\Domain\StatementTotals;
use App\Presentation\Http\GraphQL\AdminGraphQLEndpoint;
use App\Tests\TestContainer;
use LogicException;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;
use Safe\DateTimeImmutable;
use Tkotosz\Container\Container;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipelines;
use Turnout\Testing\Requests;
use Turnout\Testing\Responses;
use Turnout\Testing\StandIn;

/**
 * A port test: the GraphQL endpoint on requests, stand-ins in place of its use cases. It checks
 * the endpoint's own work: the arguments made into the use cases' commands, and each result and
 * error answered in GraphQL's shape (user errors, GraphQL errors). What the use cases do is the
 * features'.
 */
final class AdminGraphQLEndpointTest extends TestCase
{
    private const string BILL = '01a27107-56df-7b9b-a174-24084c7e6578';
    private const string PROPERTY = '01a27107-0000-7000-8000-00000000000a';

    public function testANewPropertyIsTheCommandAndIsAnswered(): void
    {
        $create = StandIn::giving(new PropertyView(self::property(), [], []));

        $answer = self::send(self::query(
            'mutation($a: PropertyAddressInput!) { createProperty(input: {name: "Flat A", address: $a}) '
            . '{ property { id name archived address { text floorDoor } identifiers { value } } '
            . 'userErrors { code } } }',
            ['a' => [
                'postcode' => '6720',
                'city' => 'Sampletown',
                'street' => 'Example utca',
                'number' => '12',
                'floorDoor' => '2/5',
            ]],
        ), [CreateProperty::class => $create]);

        self::assertEquals(
            new NewProperty('Flat A', new AddressInput('6720', 'Sampletown', 'Example utca', '12', '2/5')),
            $create->received(),
        );
        self::assertSame(['data' => ['createProperty' => [
            'property' => [
                'id' => self::PROPERTY,
                'name' => 'Flat A',
                'archived' => false,
                'address' => ['text' => '6720 Sampletown, Example utca 12 2/5', 'floorDoor' => '2/5'],
                'identifiers' => [],
            ],
            'userErrors' => [],
        ]]], Responses::json($answer));
    }

    public function testARefusalIsAUserError(): void
    {
        $answer = self::send(
            self::query(
                'mutation { createProperty(input: {name: "", address: {postcode: "1", city: "c", street: "s", '
                . 'number: "1"}}) { property { id } userErrors { path code message } } }',
            ),
            [CreateProperty::class => StandIn::giving(
                new InvalidInput('INVALID_NAME', ['name'], 'A property name is 1 to 100 characters.'),
            )],
        );

        self::assertSame(['data' => ['createProperty' => [
            'property' => null,
            'userErrors' => [
                ['path' => ['name'], 'code' => 'INVALID_NAME', 'message' => 'A property name is 1 to 100 characters.'],
            ],
        ]]], Responses::json($answer));
    }

    public function testTheBillsFilterAndCursorAreTheQueryAndThePageIsAConnection(): void
    {
        $list = StandIn::giving(new BillList([new BillView(self::bill(), 'Flat A', null)], true, 7));

        $answer = self::send(self::query(
            '{ bills(filter: {propertyId: "p1", state: PARSED, type: WATER, provider: "Alföldvíz", '
            . 'periodFrom: "2026-10-01", periodTo: "2026-10-31", inStatement: false}, first: 1, after: "Mg==") '
            . '{ nodes { id state type propertyName '
            . 'periodFrom periodTo total amountToPay currency numbers { kind } statement { id } } '
            . 'pageInfo { hasNextPage endCursor } totalCount } }',
        ), [ListBills::class => $list]);

        self::assertEquals(
            new BillsQuery(1, 2, 'p1', 'PARSED', 'WATER', 'Alföldvíz', '2026-10-01', '2026-10-31', false),
            $list->received(),
        );
        self::assertSame(['data' => ['bills' => [
            'nodes' => [[
                'id' => self::BILL,
                'state' => 'PARSED',
                'type' => 'WATER',
                'propertyName' => 'Flat A',
                'periodFrom' => '2026-10-01',
                'periodTo' => '2026-10-31',
                'total' => 3175,
                'amountToPay' => 3000,
                'currency' => 'HUF',
                'numbers' => [],
                'statement' => null,
            ]],
            'pageInfo' => ['hasNextPage' => true, 'endCursor' => 'Mw=='],
            'totalCount' => 7,
        ]]], Responses::json($answer));
    }

    public function testADraftsChangeKeepsWhatIsLeftOut(): void
    {
        $update = StandIn::giving(new NotAllowed('NOT_DRAFT', 'The statement is SENT: only a draft changes'));

        $answer = self::send(self::query(
            'mutation { updateStatement(id: "s1", input: {bills: [{billId: "b1", charge: TOTAL}, {billId: "b2"}], '
            . 'lines: [{label: "Repair", amount: 5000}]}) { statement { id } userErrors { code message } } }',
        ), [UpdateStatement::class => $update]);

        self::assertEquals(new StatementChange(
            's1',
            [new StatementBillInput('b1', 'TOTAL'), new StatementBillInput('b2', null)],
            [new StatementLineInput('Repair', 5000)],
            null,
        ), $update->received());
        self::assertSame(['data' => ['updateStatement' => [
            'statement' => null,
            'userErrors' => [['code' => 'NOT_DRAFT', 'message' => 'The statement is SENT: only a draft changes']],
        ]]], Responses::json($answer));
    }

    public function testASentStatementWithItsTotalsAndTheShareProblem(): void
    {
        $statement = new Statement(
            's1',
            self::PROPERTY,
            Month::from('2026-11') ?? throw new LogicException('no month'),
            StatementStatus::Sent,
            [new StatementBill(self::BILL, Charge::AmountToPay)],
            [],
            'November',
            new DateTimeImmutable('2026-12-01T10:00:00Z'),
            new DateTimeImmutable('2026-12-02T10:00:00Z'),
            null,
            null,
            null,
        );
        $totals = StatementTotals::of($statement, [self::BILL => self::bill()]);
        self::assertInstanceOf(StatementTotals::class, $totals);
        $send = StandIn::giving(new Sent(
            new StatementView($statement, 'Flat A', [self::BILL => self::bill()], $totals),
            'The documents could not be shared: shares is down',
        ));

        $answer = self::send(self::query(
            'mutation { markStatementSent(id: "s1", input: {approvedTotal: 3000, message: "November"}) '
            . '{ statement { status total subtotals { type amount } bills { amount charge bill { id } } sentAt '
            . 'share { url } } '
            . 'shareProblem userErrors { code } } }',
        ), [MarkStatementSent::class => $send]);

        self::assertEquals(new Sending('s1', 3000, 'November', true), $send->received());
        self::assertSame(['data' => ['markStatementSent' => [
            'statement' => [
                'status' => 'SENT',
                'total' => 3000,
                'subtotals' => [['type' => 'WATER', 'amount' => 3000]],
                'bills' => [['amount' => 3000, 'charge' => 'AMOUNT_TO_PAY', 'bill' => ['id' => self::BILL]]],
                'sentAt' => '2026-12-02T10:00:00.000Z',
                'share' => null,
            ],
            'shareProblem' => 'The documents could not be shared: shares is down',
            'userErrors' => [],
        ]]], Responses::json($answer));
    }

    public function testAStatementMarkedSentWithoutSharingItsDocuments(): void
    {
        $send = StandIn::giving(new NotAllowed('NOT_DRAFT', 'The statement is SENT already'));

        $answer = self::send(self::query(
            'mutation { markStatementSent(id: "s1", input: {approvedTotal: 3000, share: false}) '
            . '{ statement { id } shareProblem userErrors { code } } }',
        ), [MarkStatementSent::class => $send]);

        self::assertEquals(new Sending('s1', 3000, null, false), $send->received());
        self::assertSame(['data' => ['markStatementSent' => [
            'statement' => null,
            'shareProblem' => null,
            'userErrors' => [['code' => 'NOT_DRAFT']],
        ]]], Responses::json($answer));
    }

    public function testImportingIsTheRunAndItsBillsAndDuplicates(): void
    {
        $import = StandIn::giving(
            new Imported([new BillView(self::bill(), 'Flat A', null)], ['bills/import/again.pdf']),
        );

        $answer = self::send(
            self::query('mutation { importBills { bills { id } duplicates userErrors { code } } }'),
            [ImportBills::class => $import],
        );

        self::assertSame(['data' => ['importBills' => [
            'bills' => [['id' => self::BILL]],
            'duplicates' => ['bills/import/again.pdf'],
            'userErrors' => [],
        ]]], Responses::json($answer));
    }

    public function testAStoreThatIsDownIsAGraphQLError(): void
    {
        $answer = self::send(
            self::query('{ bills { totalCount } }'),
            [ListBills::class => StandIn::giving(new BrokenPipe(new RuntimeException('down'), 'ReadBills'))],
        );

        self::assertSame(200, Responses::status($answer));
        $json = Responses::json($answer);
        self::assertIsArray($json);
        self::assertArrayHasKey('errors', $json);
    }

    public function testTheSubgraphGivesItsSchemaToTheGateway(): void
    {
        $json = Responses::json(self::send(self::query('{ _service { sdl } }'), []));

        self::assertIsArray($json);
        self::assertIsArray($json['data'] ?? null);
        self::assertIsArray($json['data']['_service'] ?? null);
        self::assertIsString($json['data']['_service']['sdl'] ?? null);
        self::assertStringContainsString('type Bill @key(fields: "id")', $json['data']['_service']['sdl']);
    }

    private static function property(): Property
    {
        $name = PropertyName::from('Flat A');
        $address = Address::from('6720', 'Sampletown', 'Example utca', '12', '2/5');
        if (!$name instanceof PropertyName || !$address instanceof Address) {
            throw new LogicException('Not a property');
        }

        return new Property(self::PROPERTY, $name, $address, new DateTimeImmutable('2026-12-13T20:10:36.127Z'), null);
    }

    private static function bill(): Bill
    {
        $from = Day::from('2026-10-01');
        $to = Day::from('2026-10-31');
        if ($from === null || $to === null) {
            throw new LogicException('Not days');
        }
        $at = new DateTimeImmutable('2026-12-13T20:10:36.127Z');

        return new Bill(
            self::BILL,
            BillOrigin::Manual,
            BillState::Parsed,
            self::PROPERTY,
            new BillFields(type: BillType::Water, period: Period::from($from, $to), total: 3175, amountToPay: 3000),
            [],
            null,
            null,
            null,
            null,
            'water',
            null,
            null,
            [],
            $at,
            $at,
        );
    }

    /** @param array<string, mixed> $variables */
    private static function query(string $query, array $variables = []): ServerRequestInterface
    {
        return Requests::json('/graphql/admin', ['query' => $query, 'variables' => $variables]);
    }

    /** @param array<class-string, StandIn> $standIns */
    private static function send(ServerRequestInterface $request, array $standIns): mixed
    {
        // the resolvers run the use cases through the container's Pipelines: the stand-ins go there
        $container = TestContainer::create([
            Pipelines::class => static fn (Container $c): Pipelines => new Pipelines($c)->with($standIns),
        ]);
        $endpoint = $container->get(Pipelines::class)->resolve(AdminGraphQLEndpoint::class);
        $answer = $endpoint($request);
        if ($answer instanceof NotAccepted) {
            throw new LogicException('The endpoint did not take the request');
        }

        return $answer;
    }
}
