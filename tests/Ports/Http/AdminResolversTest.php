<?php

declare(strict_types=1);

namespace App\Tests\Ports\Http;

use App\Application\AddManualBill\AddManualBill;
use App\Application\AddManualBill\Data\ManualBill;
use App\Application\ArchiveProperty\ArchiveProperty;
use App\Application\AssignBill\AssignBill;
use App\Application\AssignBill\Data\Assignment;
use App\Application\ChangeRecurringAmount\ChangeRecurringAmount;
use App\Application\ChangeRecurringAmount\Data\AmountChange;
use App\Application\CorrectBill\CorrectBill;
use App\Application\CorrectBill\Data\Correction;
use App\Application\CreateStatement\CreateStatement;
use App\Application\CreateStatement\Data\NewStatement;
use App\Application\DefineRecurringBill\Data\NewRecurringBill;
use App\Application\DefineRecurringBill\DefineRecurringBill;
use App\Application\DeleteBill\DeleteBill;
use App\Application\DeleteStatement\DeleteStatement;
use App\Application\EndRecurringBill\Data\RecurringEnd;
use App\Application\EndRecurringBill\EndRecurringBill;
use App\Application\ForgetIdentifier\Data\IdentifierToForget;
use App\Application\ForgetIdentifier\ForgetIdentifier;
use App\Application\ForgetPersonalIdentifier\Data\PersonalIdentifierToForget;
use App\Application\ForgetPersonalIdentifier\ForgetPersonalIdentifier;
use App\Application\ListBills\Data\BillsQuery;
use App\Application\ListBills\ListBills;
use App\Application\ListPersonalIdentifiers\Data\PersonalIdentifiersQuery;
use App\Application\ListPersonalIdentifiers\ListPersonalIdentifiers;
use App\Application\ListProperties\Data\PropertiesQuery;
use App\Application\ListProperties\Data\PropertyList;
use App\Application\ListProperties\ListProperties;
use App\Application\ListStatements\Data\StatementsQuery;
use App\Application\ListStatements\ListStatements;
use App\Application\MarkHandledOutside\Data\HandledOutsideMarking;
use App\Application\MarkHandledOutside\MarkHandledOutside;
use App\Application\MarkStatementPaid\MarkStatementPaid;
use App\Application\ReparseBills\Data\Reparse;
use App\Application\ReparseBills\ReparseBills;
use App\Application\Shared\AddressInput;
use App\Application\Shared\ById;
use App\Application\Shared\StatementBillInput;
use App\Application\Shared\StatementLineInput;
use App\Application\ShareStatement\ShareStatement;
use App\Application\ShowBill\ShowBill;
use App\Application\ShowCosts\Data\CostsQuery;
use App\Application\ShowCosts\ShowCosts;
use App\Application\ShowProperty\ShowProperty;
use App\Application\ShowRecurringCosts\Data\RecurringCostsQuery;
use App\Application\ShowRecurringCosts\Data\RecurringCostsView;
use App\Application\ShowRecurringCosts\ShowRecurringCosts;
use App\Application\ShowStatement\ShowStatement;
use App\Application\UnmarkHandledOutside\UnmarkHandledOutside;
use App\Application\UpdateProperty\Data\PropertyChange;
use App\Application\UpdateProperty\UpdateProperty;
use App\Application\Views\BillList;
use App\Application\Views\PersonalIdentifierList;
use App\Application\Views\StatementList;
use App\Application\VoidStatement\VoidStatement;
use App\Domain\CostGrouping;
use App\Domain\Costs;
use App\Domain\Month;
use App\Domain\NotFound;
use App\Domain\RecurringCosts;
use App\Presentation\Http\GraphQL\AdminGraphQLEndpoint;
use App\Tests\TestContainer;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tkotosz\Container\Container;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipelines;
use Turnout\Testing\Requests;
use Turnout\Testing\Responses;
use Turnout\Testing\StandIn;

/**
 * A port test for every resolver AdminGraphQLEndpointTest leaves out: the GraphQL operation made
 * into its use case's command (the translation only; a mapping typo here would pass every
 * scenario). Each use case's stand-in gives an answer of the right kind (a not-found is a user
 * error or null), so the answer is GraphQL data, never an error.
 */
final class AdminResolversTest extends TestCase
{
    /** @return iterable<string, array{string, class-string, object, object}> */
    public static function operations(): iterable
    {
        $missing = new NotFound('x', 'No such thing');
        $address = '{postcode: "6720", city: "Sampletown", street: "Example utca", number: "12", floorDoor: "2/5"}';

        yield 'properties' => [
            '{ properties(archivedToo: true) { id } }',
            ListProperties::class,
            new PropertiesQuery(true),
            new PropertyList([]),
        ];
        yield 'property' => ['{ property(id: "p1") { id } }', ShowProperty::class, new ById('p1'), $missing];
        yield 'bill' => ['{ bill(id: "b1") { id } }', ShowBill::class, new ById('b1'), $missing];
        yield 'statement' => ['{ statement(id: "s1") { id } }', ShowStatement::class, new ById('s1'), $missing];
        yield 'statements' => [
            '{ statements(filter: {propertyId: "p1", status: SENT}, first: 5) { totalCount } }',
            ListStatements::class,
            new StatementsQuery(5, 0, 'p1', 'SENT'),
            new StatementList([], false, 0),
        ];
        yield 'updateProperty' => [
            "mutation { updateProperty(id: \"p1\", input: {name: \"Flat B\", address: $address}) "
            . '{ userErrors { code } } }',
            UpdateProperty::class,
            new PropertyChange('p1', 'Flat B', new AddressInput('6720', 'Sampletown', 'Example utca', '12', '2/5')),
            $missing,
        ];
        yield 'updateProperty, the name only' => [
            'mutation { updateProperty(id: "p1", input: {name: "Flat B"}) { userErrors { code } } }',
            UpdateProperty::class,
            new PropertyChange('p1', 'Flat B', null),
            $missing,
        ];
        yield 'archiveProperty' => [
            'mutation { archiveProperty(id: "p1") { userErrors { code } } }',
            ArchiveProperty::class,
            new ById('p1'),
            $missing,
        ];
        yield 'forgetIdentifier' => [
            'mutation { forgetIdentifier(input: {propertyId: "p1", value: "VIZ-1"}) { userErrors { code } } }',
            ForgetIdentifier::class,
            new IdentifierToForget('p1', 'VIZ-1'),
            $missing,
        ];
        yield 'assignBill' => [
            'mutation { assignBill(input: {billId: "b1", propertyId: "p1"}) { userErrors { code } } }',
            AssignBill::class,
            new Assignment('b1', 'p1'),
            $missing,
        ];
        yield 'assignBill, to the owner' => [
            'mutation { assignBill(input: {billId: "b1", personal: true}) { userErrors { code } } }',
            AssignBill::class,
            new Assignment('b1', null),
            $missing,
        ];
        yield 'bills, the owner\'s own' => [
            '{ bills(filter: {personal: true}, first: 3) { totalCount } }',
            ListBills::class,
            new BillsQuery(3, 0, personal: true),
            new BillList([], false, 0),
        ];
        $month = Month::from('2026-12') ?? throw new LogicException('A month');
        yield 'costs' => [
            '{ costs(from: "2026-01", to: "2026-12", groupBy: TYPE) { totals { amount } unassigned } }',
            ShowCosts::class,
            new CostsQuery('2026-01', '2026-12', 'TYPE'),
            Costs::of([], $month, $month, CostGrouping::Type, []),
        ];
        yield 'recurringCosts' => [
            '{ recurringCosts(month: "2026-12") { month perMonth { amount } } }',
            ShowRecurringCosts::class,
            new RecurringCostsQuery('2026-12'),
            new RecurringCostsView(RecurringCosts::of([], $month), []),
        ];
        yield 'personalIdentifiers' => [
            '{ personalIdentifiers { value kind } }',
            ListPersonalIdentifiers::class,
            new PersonalIdentifiersQuery(),
            new PersonalIdentifierList([]),
        ];
        yield 'forgetPersonalIdentifier' => [
            'mutation { forgetPersonalIdentifier(value: "C-1") { userErrors { code } } }',
            ForgetPersonalIdentifier::class,
            new PersonalIdentifierToForget('C-1'),
            $missing,
        ];
        yield 'correctBill' => [
            'mutation { correctBill(id: "b1", input: {provider: "MVM Next", type: GAS, number: "N-1", '
            . 'issuedOn: "2026-11-13", periodFrom: "2026-10-01", periodTo: "2026-10-31", dueOn: "2026-11-30", '
            . 'kind: SETTLEMENT, total: 100, amountToPay: 90, balance: -10, currency: "EUR"}) '
            . '{ userErrors { code } } }',
            CorrectBill::class,
            new Correction(
                'b1',
                'MVM Next',
                'GAS',
                'N-1',
                '2026-11-13',
                '2026-10-01',
                '2026-10-31',
                '2026-11-30',
                'SETTLEMENT',
                100,
                90,
                -10,
                'EUR',
            ),
            $missing,
        ];
        yield 'reparseBills, one' => [
            'mutation { reparseBills(id: "b1") { userErrors { code } } }',
            ReparseBills::class,
            new Reparse('b1'),
            $missing,
        ];
        yield 'reparseBills, all' => [
            'mutation { reparseBills { userErrors { code } } }',
            ReparseBills::class,
            new Reparse(null),
            $missing,
        ];
        yield 'addManualBill' => [
            'mutation { addManualBill(input: {propertyId: "p1", type: HEATING, periodFrom: "2026-10-01", '
            . 'periodTo: "2026-10-31", amount: 8000, label: "heating share", documentFileId: "f1"}) '
            . '{ userErrors { code } } }',
            AddManualBill::class,
            new ManualBill('p1', 'HEATING', '2026-10-01', '2026-10-31', 8000, 'heating share', 'f1', 'HUF'),
            $missing,
        ];
        yield 'addManualBill, the owner\'s own' => [
            'mutation { addManualBill(input: {personal: true, type: INSURANCE, periodFrom: "2026-11-05", '
            . 'periodTo: "2027-11-04", amount: 90, currency: "EUR"}) { userErrors { code } } }',
            AddManualBill::class,
            new ManualBill(null, 'INSURANCE', '2026-11-05', '2027-11-04', 90, null, null, 'EUR'),
            $missing,
        ];
        yield 'deleteBill' => [
            'mutation { deleteBill(id: "b1") { userErrors { code } } }',
            DeleteBill::class,
            new ById('b1'),
            $missing,
        ];
        yield 'markBillsHandledOutside' => [
            'mutation { markBillsHandledOutside(input: {billIds: ["b1", "b2"], note: "passed on before the hub"}) '
            . '{ userErrors { code } } }',
            MarkHandledOutside::class,
            new HandledOutsideMarking(['b1', 'b2'], 'passed on before the hub'),
            $missing,
        ];
        yield 'unmarkBillHandledOutside' => [
            'mutation { unmarkBillHandledOutside(id: "b1") { userErrors { code } } }',
            UnmarkHandledOutside::class,
            new ById('b1'),
            $missing,
        ];
        yield 'defineRecurringBill' => [
            'mutation { defineRecurringBill(input: {propertyId: "p1", label: "rent", type: RENT, amount: 150000, '
            . 'firstMonth: "2026-10", lastMonth: "2027-09"}) { userErrors { code } } }',
            DefineRecurringBill::class,
            new NewRecurringBill('p1', 'rent', 'RENT', 150000, '2026-10', '2027-09', 'HUF'),
            $missing,
        ];
        yield 'defineRecurringBill, the owner\'s own, yearly' => [
            'mutation { defineRecurringBill(input: {personal: true, label: "premium", type: INSURANCE, amount: 60000, '
            . 'firstMonth: "2026-02", frequency: YEARLY}) { userErrors { code } } }',
            DefineRecurringBill::class,
            new NewRecurringBill(null, 'premium', 'INSURANCE', 60000, '2026-02', null, 'HUF', 'YEARLY'),
            $missing,
        ];
        yield 'changeRecurringAmount' => [
            'mutation { changeRecurringAmount(input: {recurringBillId: "r1", fromMonth: "2027-01", amount: 160000}) '
            . '{ userErrors { code } } }',
            ChangeRecurringAmount::class,
            new AmountChange('r1', '2027-01', 160000),
            $missing,
        ];
        yield 'endRecurringBill' => [
            'mutation { endRecurringBill(input: {recurringBillId: "r1", lastMonth: "2027-06"}) '
            . '{ userErrors { code } } }',
            EndRecurringBill::class,
            new RecurringEnd('r1', '2027-06'),
            $missing,
        ];
        yield 'createStatement' => [
            'mutation { createStatement(input: {propertyId: "p1", month: "2026-11", bills: [{billId: "b1"}, '
            . '{billId: "b2", charge: TOTAL}], lines: [{label: "Repair", amount: 5000}], message: "Hi"}) '
            . '{ userErrors { code } } }',
            CreateStatement::class,
            new NewStatement(
                'p1',
                '2026-11',
                [new StatementBillInput('b1', null), new StatementBillInput('b2', 'TOTAL')],
                [new StatementLineInput('Repair', 5000)],
                'Hi',
            ),
            $missing,
        ];
        yield 'deleteStatement' => [
            'mutation { deleteStatement(id: "s1") { userErrors { code } } }',
            DeleteStatement::class,
            new ById('s1'),
            $missing,
        ];
        yield 'markStatementPaid' => [
            'mutation { markStatementPaid(id: "s1") { userErrors { code } } }',
            MarkStatementPaid::class,
            new ById('s1'),
            $missing,
        ];
        yield 'voidStatement' => [
            'mutation { voidStatement(id: "s1") { userErrors { code } } }',
            VoidStatement::class,
            new ById('s1'),
            $missing,
        ];
        yield 'shareStatement' => [
            'mutation { shareStatement(id: "s1") { userErrors { code } } }',
            ShareStatement::class,
            new ById('s1'),
            $missing,
        ];
    }

    /** @return iterable<string, array{string}> */
    public static function placesNotExactlyOne(): iterable
    {
        yield 'assignBill with both' => [
            'mutation { assignBill(input: {billId: "b1", propertyId: "p1", personal: true}) '
            . '{ bill { id } userErrors { code path } } }',
        ];
        yield 'addManualBill with neither' => [
            'mutation { addManualBill(input: {type: PHONE, periodFrom: "2026-11-01", periodTo: "2026-11-30", '
            . 'amount: 5000}) { bill { id } userErrors { code path } } }',
        ];
        yield 'defineRecurringBill with both' => [
            'mutation { defineRecurringBill(input: {propertyId: "p1", personal: true, label: "rent", type: RENT, '
            . 'amount: 1, firstMonth: "2026-10"}) { recurringBill { id } userErrors { code path } } }',
        ];
    }

    /** A property and personal, or neither: refused before any use case runs. */
    #[DataProvider('placesNotExactlyOne')]
    public function testABillsPlaceIsAPropertyOrTheOwnersOwnExactly(string $query): void
    {
        $endpoint = TestContainer::create()->get(Pipelines::class)->resolve(AdminGraphQLEndpoint::class);

        $answer = $endpoint(Requests::json('/graphql/admin', ['query' => $query]));
        if ($answer instanceof NotAccepted) {
            throw new LogicException('The endpoint did not take the request');
        }

        $json = Responses::json($answer);
        self::assertIsArray($json);
        self::assertArrayNotHasKey('errors', $json);
        $data = $json['data'] ?? null;
        self::assertIsArray($data);
        $payload = array_values($data)[0] ?? null;
        self::assertIsArray($payload);
        self::assertSame([['code' => 'INVALID_PLACE', 'path' => ['input', 'propertyId']]], $payload['userErrors']);
    }

    /** @param class-string $useCase */
    #[DataProvider('operations')]
    public function testTheOperationIsItsUseCasesCommand(
        string $query,
        string $useCase,
        object $command,
        object $gives,
    ): void {
        $standIn = StandIn::giving($gives);
        $container = TestContainer::create([
            Pipelines::class => static fn (Container $c): Pipelines => new Pipelines($c)->with([$useCase => $standIn]),
        ]);
        $endpoint = $container->get(Pipelines::class)->resolve(AdminGraphQLEndpoint::class);

        $answer = $endpoint(Requests::json('/graphql/admin', ['query' => $query]));
        if ($answer instanceof NotAccepted) {
            throw new LogicException('The endpoint did not take the request');
        }

        self::assertEquals($command, $standIn->received());
        $json = Responses::json($answer);
        self::assertIsArray($json);
        self::assertArrayNotHasKey('errors', $json);
    }
}
