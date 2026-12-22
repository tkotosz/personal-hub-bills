<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL;

use App\Application\AddManualBill\AddManualBill;
use App\Application\AddManualBill\Data\ManualBill;
use App\Application\ArchiveProperty\ArchiveProperty;
use App\Application\AssignBill\AssignBill;
use App\Application\AssignBill\Data\Assignment;
use App\Application\ChangeRecurringAmount\ChangeRecurringAmount;
use App\Application\ChangeRecurringAmount\Data\AmountChange;
use App\Application\CorrectBill\CorrectBill;
use App\Application\CorrectBill\Data\Correction;
use App\Application\CreateProperty\CreateProperty;
use App\Application\CreateProperty\Data\NewProperty;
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
use App\Application\ImportBills\Data\Imported;
use App\Application\ImportBills\Data\ImportRun;
use App\Application\ImportBills\ImportBills;
use App\Application\ListBills\Data\BillsQuery;
use App\Application\ListBills\ListBills;
use App\Application\ListPersonalIdentifiers\Data\PersonalIdentifiersQuery;
use App\Application\ListPersonalIdentifiers\ListPersonalIdentifiers;
use App\Application\ListProperties\Data\PropertiesQuery;
use App\Application\ListProperties\ListProperties;
use App\Application\ListStatements\Data\StatementsQuery;
use App\Application\ListStatements\ListStatements;
use App\Application\MarkHandledOutside\Data\HandledOutsideMarking;
use App\Application\MarkHandledOutside\Data\Marked;
use App\Application\MarkHandledOutside\MarkHandledOutside;
use App\Application\MarkStatementPaid\MarkStatementPaid;
use App\Application\MarkStatementSent\Data\Sending;
use App\Application\MarkStatementSent\Data\Sent;
use App\Application\MarkStatementSent\MarkStatementSent;
use App\Application\ReparseBills\Data\Reparse;
use App\Application\ReparseBills\Data\Reparsed;
use App\Application\ReparseBills\ReparseBills;
use App\Application\Shared\ById;
use App\Application\Shared\RecurringView;
use App\Application\ShareStatement\ShareStatement;
use App\Application\ShowBill\ShowBill;
use App\Application\ShowCosts\Data\CostsQuery;
use App\Application\ShowCosts\ShowCosts;
use App\Application\ShowProperty\ShowProperty;
use App\Application\ShowRecurringCosts\Data\RecurringCostsQuery;
use App\Application\ShowRecurringCosts\ShowRecurringCosts;
use App\Application\ShowStatement\ShowStatement;
use App\Application\UnmarkHandledOutside\UnmarkHandledOutside;
use App\Application\UpdateProperty\Data\PropertyChange;
use App\Application\UpdateProperty\UpdateProperty;
use App\Application\UpdateStatement\Data\StatementChange;
use App\Application\UpdateStatement\UpdateStatement;
use App\Application\Views\BillView;
use App\Application\Views\PersonalIdentifierList;
use App\Application\Views\PropertyView;
use App\Application\Views\StatementView;
use App\Application\VoidStatement\VoidStatement;
use App\Domain\InvalidInput;
use App\Domain\NotAllowed;
use App\Domain\NotFound;
use Closure;
use GraphQL\Error\UserError;
use RuntimeException;
use Tkotosz\GraphQLFederation\Subgraph;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;

use function Safe\file_get_contents;

/**
 * The admin GraphQL subgraph (`schema/admin.graphql`, a Federation v2 subgraph): each field
 * resolved by running a use case. Expected problems come back as `userErrors`; a store or a
 * service that is down (a `BrokenPipe`) is a GraphQL error, as the conventions say.
 */
final class AdminSubgraph
{
    private ?Subgraph $subgraph = null;

    public function __construct(private readonly Pipelines $pipelines)
    {
    }

    public function subgraph(): Subgraph
    {
        return $this->subgraph ??= new Subgraph(
            sdl: file_get_contents(dirname(__DIR__, 4) . '/schema/admin.graphql'),
            resolvers: [
                'Query.properties' => fn (mixed $r, array $a): array => $this->properties($a),
                'Query.property' => fn (mixed $r, array $a): ?array => $this->property(self::id($a)),
                'Query.bills' => fn (mixed $r, array $a): array => $this->bills($a),
                'Query.bill' => fn (mixed $r, array $a): ?array => $this->bill(self::id($a)),
                'Query.statements' => fn (mixed $r, array $a): array => $this->statements($a),
                'Query.statement' => fn (mixed $r, array $a): ?array => $this->statement(self::id($a)),
                'Query.costs' => fn (mixed $r, array $a): array => $this->costs($a),
                'Query.recurringCosts' => fn (mixed $r, array $a): array => $this->recurringCosts($a),
                'Query.personalIdentifiers' => fn (): array => $this->personalIdentifiers(),
                'Mutation.createProperty' => fn (mixed $r, array $a): array => $this->createProperty($a),
                'Mutation.updateProperty' => fn (mixed $r, array $a): array => $this->updateProperty($a),
                'Mutation.archiveProperty' => fn (mixed $r, array $a): array => self::payload(
                    $this->pipelines->run(ArchiveProperty::class, new ById(self::id($a))),
                    'property',
                    Shapes::property(...),
                ),
                'Mutation.forgetIdentifier' => fn (mixed $r, array $a): array => $this->forgetIdentifier($a),
                'Mutation.forgetPersonalIdentifier' => fn (mixed $r, array $a): array => $this->forgetPersonal($a),
                'Mutation.importBills' => fn (): array => $this->importBills(),
                'Mutation.assignBill' => fn (mixed $r, array $a): array => $this->assignBill($a),
                'Mutation.correctBill' => fn (mixed $r, array $a): array => $this->correctBill($a),
                'Mutation.reparseBills' => fn (mixed $r, array $a): array => $this->reparseBills($a),
                'Mutation.addManualBill' => fn (mixed $r, array $a): array => $this->addManualBill($a),
                'Mutation.deleteBill' => fn (mixed $r, array $a): array => self::payload(
                    $this->pipelines->run(DeleteBill::class, new ById(self::id($a))),
                    'bill',
                    Shapes::bill(...),
                ),
                'Mutation.markBillsHandledOutside' => fn (mixed $r, array $a): array => $this->markHandled($a),
                'Mutation.unmarkBillHandledOutside' => fn (mixed $r, array $a): array => self::payload(
                    $this->pipelines->run(UnmarkHandledOutside::class, new ById(self::id($a))),
                    'bill',
                    Shapes::bill(...),
                ),
                'Mutation.defineRecurringBill' => fn (mixed $r, array $a): array => $this->defineRecurring($a),
                'Mutation.changeRecurringAmount' => fn (mixed $r, array $a): array => $this->changeAmount($a),
                'Mutation.endRecurringBill' => fn (mixed $r, array $a): array => $this->endRecurring($a),
                'Mutation.createStatement' => fn (mixed $r, array $a): array => $this->createStatement($a),
                'Mutation.updateStatement' => fn (mixed $r, array $a): array => $this->updateStatement($a),
                'Mutation.deleteStatement' => fn (mixed $r, array $a): array => self::payload(
                    $this->pipelines->run(DeleteStatement::class, new ById(self::id($a))),
                    'statement',
                    Shapes::statement(...),
                ),
                'Mutation.markStatementSent' => fn (mixed $r, array $a): array => $this->markSent($a),
                'Mutation.markStatementPaid' => fn (mixed $r, array $a): array => self::payload(
                    $this->pipelines->run(MarkStatementPaid::class, new ById(self::id($a))),
                    'statement',
                    Shapes::statement(...),
                ),
                'Mutation.voidStatement' => fn (mixed $r, array $a): array => self::payload(
                    $this->pipelines->run(VoidStatement::class, new ById(self::id($a))),
                    'statement',
                    Shapes::statement(...),
                ),
                'Mutation.shareStatement' => fn (mixed $r, array $a): array => self::payload(
                    $this->pipelines->run(ShareStatement::class, new ById(self::id($a))),
                    'statement',
                    Shapes::statement(...),
                ),
            ],
            references: [
                'Property' => fn (array $key): ?array => $this->property(self::id($key)),
                'Bill' => fn (array $key): ?array => $this->bill(self::id($key)),
                'Statement' => fn (array $key): ?array => $this->statement(self::id($key)),
            ],
        );
    }

    /**
     * @param array<string, mixed> $args
     * @return list<array<string, mixed>>
     */
    private function properties(array $args): array
    {
        $list = $this->pipelines->run(
            ListProperties::class,
            new PropertiesQuery(Arguments::bool($args, 'archivedToo') ?? false),
        );
        if ($list instanceof BrokenPipe) {
            throw new RuntimeException('The properties could not be read', 0, $list->exception);
        }

        return array_map(Shapes::property(...), $list->properties);
    }

    /** @return array<string, mixed>|null */
    private function property(string $id): ?array
    {
        return self::found($this->pipelines->run(ShowProperty::class, new ById($id)), Shapes::property(...));
    }

    /** @return array<string, mixed>|null */
    private function bill(string $id): ?array
    {
        return self::found($this->pipelines->run(ShowBill::class, new ById($id)), Shapes::bill(...));
    }

    /** @return array<string, mixed>|null */
    private function statement(string $id): ?array
    {
        return self::found($this->pipelines->run(ShowStatement::class, new ById($id)), Shapes::statement(...));
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function bills(array $args): array
    {
        [$first, $offset] = Arguments::paging($args);
        $filter = Arguments::input($args, 'filter');
        $page = $this->pipelines->run(ListBills::class, new BillsQuery(
            $first,
            $offset,
            Arguments::string($filter, 'propertyId'),
            Arguments::string($filter, 'state'),
            Arguments::string($filter, 'type'),
            Arguments::string($filter, 'provider'),
            Arguments::string($filter, 'periodFrom'),
            Arguments::string($filter, 'periodTo'),
            Arguments::bool($filter, 'inStatement'),
            Arguments::bool($filter, 'personal'),
        ));

        return match (true) {
            $page instanceof InvalidInput => throw new UserError($page->message),
            $page instanceof BrokenPipe => throw new RuntimeException(
                'The bills could not be read',
                0,
                $page->exception,
            ),
            default => Shapes::page(
                array_map(Shapes::bill(...), $page->bills),
                $page->hasNextPage,
                $page->totalCount,
                $offset,
            ),
        };
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function statements(array $args): array
    {
        [$first, $offset] = Arguments::paging($args);
        $filter = Arguments::input($args, 'filter');
        $page = $this->pipelines->run(ListStatements::class, new StatementsQuery(
            $first,
            $offset,
            Arguments::string($filter, 'propertyId'),
            Arguments::string($filter, 'status'),
        ));

        return match (true) {
            $page instanceof InvalidInput => throw new UserError($page->message),
            $page instanceof BrokenPipe => throw new RuntimeException(
                'The statements could not be read',
                0,
                $page->exception,
            ),
            default => Shapes::page(
                array_map(Shapes::statement(...), $page->statements),
                $page->hasNextPage,
                $page->totalCount,
                $offset,
            ),
        };
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function createProperty(array $args): array
    {
        $input = Arguments::input($args);

        return self::payload($this->pipelines->run(CreateProperty::class, new NewProperty(
            Arguments::string($input, 'name') ?? '',
            Arguments::address(Arguments::input($input, 'address')),
        )), 'property', Shapes::property(...));
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function updateProperty(array $args): array
    {
        $input = Arguments::input($args);
        $address = Arguments::input($input, 'address');

        return self::payload($this->pipelines->run(UpdateProperty::class, new PropertyChange(
            self::id($args),
            Arguments::string($input, 'name'),
            $address === [] ? null : Arguments::address($address),
        )), 'property', Shapes::property(...));
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function forgetIdentifier(array $args): array
    {
        $input = Arguments::input($args);

        return self::payload($this->pipelines->run(ForgetIdentifier::class, new IdentifierToForget(
            Arguments::string($input, 'propertyId') ?? '',
            Arguments::string($input, 'value') ?? '',
        )), 'property', Shapes::property(...));
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function forgetPersonal(array $args): array
    {
        $result = $this->pipelines->run(
            ForgetPersonalIdentifier::class,
            new PersonalIdentifierToForget(Arguments::string($args, 'value') ?? ''),
        );

        return match (true) {
            $result instanceof BrokenPipe => throw new RuntimeException(
                'The number could not be forgotten',
                0,
                $result->exception,
            ),
            $result instanceof PersonalIdentifierList => [
                'identifiers' => array_map(Shapes::personalIdentifier(...), $result->identifiers),
                'userErrors' => [],
            ],
            default => ['identifiers' => [], 'userErrors' => Shapes::userErrors($result)],
        };
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function costs(array $args): array
    {
        $costs = $this->pipelines->run(ShowCosts::class, new CostsQuery(
            Arguments::string($args, 'from') ?? '',
            Arguments::string($args, 'to') ?? '',
            Arguments::string($args, 'groupBy') ?? 'MONTH',
        ));

        return match (true) {
            $costs instanceof InvalidInput => throw new UserError($costs->message),
            $costs instanceof BrokenPipe => throw new RuntimeException(
                'The costs could not be read',
                0,
                $costs->exception,
            ),
            default => Shapes::costs($costs),
        };
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function recurringCosts(array $args): array
    {
        $costs = $this->pipelines->run(
            ShowRecurringCosts::class,
            new RecurringCostsQuery(Arguments::string($args, 'month')),
        );

        return match (true) {
            $costs instanceof InvalidInput => throw new UserError($costs->message),
            $costs instanceof BrokenPipe => throw new RuntimeException(
                'The recurring costs could not be read',
                0,
                $costs->exception,
            ),
            default => Shapes::recurringCosts($costs),
        };
    }

    /** @return list<array<string, mixed>> */
    private function personalIdentifiers(): array
    {
        $list = $this->pipelines->run(ListPersonalIdentifiers::class, new PersonalIdentifiersQuery());
        if ($list instanceof BrokenPipe) {
            throw new RuntimeException('The personal identifiers could not be read', 0, $list->exception);
        }

        return array_map(Shapes::personalIdentifier(...), $list->identifiers);
    }

    /** @return array<string, mixed> */
    private function importBills(): array
    {
        $imported = $this->pipelines->run(ImportBills::class, new ImportRun());
        if ($imported instanceof BrokenPipe) {
            throw new RuntimeException('The drop folder could not be imported', 0, $imported->exception);
        }

        return self::imported($imported);
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function assignBill(array $args): array
    {
        $input = Arguments::input($args);
        $place = self::place($input);
        if ($place instanceof InvalidInput) {
            return ['bill' => null, 'userErrors' => Shapes::userErrors($place)];
        }

        return self::payload($this->pipelines->run(AssignBill::class, new Assignment(
            Arguments::string($input, 'billId') ?? '',
            $place,
        )), 'bill', Shapes::bill(...));
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function correctBill(array $args): array
    {
        $input = Arguments::input($args);

        return self::payload($this->pipelines->run(CorrectBill::class, new Correction(
            self::id($args),
            Arguments::string($input, 'provider'),
            Arguments::string($input, 'type'),
            Arguments::string($input, 'number'),
            Arguments::string($input, 'issuedOn'),
            Arguments::string($input, 'periodFrom'),
            Arguments::string($input, 'periodTo'),
            Arguments::string($input, 'dueOn'),
            Arguments::string($input, 'kind'),
            Arguments::int($input, 'total'),
            Arguments::int($input, 'amountToPay'),
            Arguments::int($input, 'balance'),
            Arguments::string($input, 'currency'),
        )), 'bill', Shapes::bill(...));
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function reparseBills(array $args): array
    {
        $result = $this->pipelines->run(ReparseBills::class, new Reparse(Arguments::string($args, 'id')));

        return match (true) {
            $result instanceof BrokenPipe => throw new RuntimeException(
                'The bills could not be read',
                0,
                $result->exception,
            ),
            $result instanceof Reparsed => [
                'bills' => array_map(Shapes::bill(...), $result->bills),
                'userErrors' => [],
            ],
            default => ['bills' => [], 'userErrors' => Shapes::userErrors($result)],
        };
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function addManualBill(array $args): array
    {
        $input = Arguments::input($args);
        $place = self::place($input);
        if ($place instanceof InvalidInput) {
            return ['bill' => null, 'userErrors' => Shapes::userErrors($place)];
        }

        return self::payload($this->pipelines->run(AddManualBill::class, new ManualBill(
            $place,
            Arguments::string($input, 'type') ?? '',
            Arguments::string($input, 'periodFrom') ?? '',
            Arguments::string($input, 'periodTo') ?? '',
            Arguments::int($input, 'amount') ?? 0,
            Arguments::string($input, 'label'),
            Arguments::string($input, 'documentFileId'),
            Arguments::string($input, 'currency') ?? 'HUF',
        )), 'bill', Shapes::bill(...));
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function markHandled(array $args): array
    {
        $input = Arguments::input($args);
        $ids = is_array($input['billIds'] ?? null) ? array_values(array_filter($input['billIds'], is_string(...))) : [];
        $marked = $this->pipelines->run(
            MarkHandledOutside::class,
            new HandledOutsideMarking($ids, Arguments::string($input, 'note') ?? ''),
        );

        return match (true) {
            $marked instanceof BrokenPipe => throw new RuntimeException(
                'The bills could not be marked',
                0,
                $marked->exception,
            ),
            $marked instanceof Marked => ['bills' => array_map(Shapes::bill(...), $marked->bills), 'userErrors' => []],
            default => ['bills' => [], 'userErrors' => Shapes::userErrors($marked)],
        };
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function defineRecurring(array $args): array
    {
        $input = Arguments::input($args);
        $place = self::place($input);
        if ($place instanceof InvalidInput) {
            return self::recurringPayload($place);
        }

        return self::recurringPayload($this->pipelines->run(DefineRecurringBill::class, new NewRecurringBill(
            $place,
            Arguments::string($input, 'label') ?? '',
            Arguments::string($input, 'type') ?? '',
            Arguments::int($input, 'amount') ?? 0,
            Arguments::string($input, 'firstMonth') ?? '',
            Arguments::string($input, 'lastMonth'),
            Arguments::string($input, 'currency') ?? 'HUF',
            Arguments::string($input, 'frequency') ?? 'MONTHLY',
        )));
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function changeAmount(array $args): array
    {
        $input = Arguments::input($args);

        return self::recurringPayload($this->pipelines->run(ChangeRecurringAmount::class, new AmountChange(
            Arguments::string($input, 'recurringBillId') ?? '',
            Arguments::string($input, 'fromMonth') ?? '',
            Arguments::int($input, 'amount') ?? 0,
        )));
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function endRecurring(array $args): array
    {
        $input = Arguments::input($args);

        return self::recurringPayload($this->pipelines->run(EndRecurringBill::class, new RecurringEnd(
            Arguments::string($input, 'recurringBillId') ?? '',
            Arguments::string($input, 'lastMonth') ?? '',
        )));
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function createStatement(array $args): array
    {
        $input = Arguments::input($args);

        return self::payload($this->pipelines->run(CreateStatement::class, new NewStatement(
            Arguments::string($input, 'propertyId') ?? '',
            Arguments::string($input, 'month') ?? '',
            Arguments::statementBills($input) ?? [],
            Arguments::statementLines($input) ?? [],
            Arguments::string($input, 'message'),
        )), 'statement', Shapes::statement(...));
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function updateStatement(array $args): array
    {
        $input = Arguments::input($args);

        return self::payload($this->pipelines->run(UpdateStatement::class, new StatementChange(
            self::id($args),
            Arguments::statementBills($input),
            Arguments::statementLines($input),
            Arguments::string($input, 'message'),
        )), 'statement', Shapes::statement(...));
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function markSent(array $args): array
    {
        $input = Arguments::input($args);
        $sent = $this->pipelines->run(MarkStatementSent::class, new Sending(
            self::id($args),
            Arguments::int($input, 'approvedTotal') ?? 0,
            Arguments::string($input, 'message'),
            Arguments::bool($input, 'share') ?? true,
        ));

        return match (true) {
            $sent instanceof BrokenPipe => throw new RuntimeException(
                'The statement could not be saved',
                0,
                $sent->exception,
            ),
            $sent instanceof Sent => [
                'statement' => Shapes::statement($sent->statement),
                'shareProblem' => $sent->shareProblem,
                'userErrors' => [],
            ],
            default => ['statement' => null, 'shareProblem' => null, 'userErrors' => Shapes::userErrors($sent)],
        };
    }

    /** @return array<string, mixed> */
    private static function imported(Imported $imported): array
    {
        return [
            'bills' => array_map(Shapes::bill(...), $imported->bills),
            'duplicates' => $imported->duplicates,
            'failed' => $imported->failed,
            'userErrors' => [],
        ];
    }

    /** @return array<string, mixed> */
    private static function recurringPayload(RecurringView|NotFound|InvalidInput|BrokenPipe $result): array
    {
        return match (true) {
            $result instanceof BrokenPipe => throw new RuntimeException(
                'The recurring bill could not be saved',
                0,
                $result->exception,
            ),
            $result instanceof RecurringView => [
                'recurringBill' => Shapes::recurring($result->recurring),
                'bills' => array_map(Shapes::bill(...), $result->made),
                'removedBillIds' => $result->removed,
                'userErrors' => [],
            ],
            default => [
                'recurringBill' => null,
                'bills' => [],
                'removedBillIds' => [],
                'userErrors' => Shapes::userErrors($result),
            ],
        };
    }

    /**
     * A mutation's payload: the thing it changed under its key, or the user errors; a use case
     * that broke is a GraphQL error.
     *
     * @template T of PropertyView|BillView|StatementView
     * @param T|InvalidInput|NotFound|NotAllowed|BrokenPipe $result
     * @param Closure(T): array<string, mixed> $shape
     * @return array<string, mixed>
     */
    private static function payload(mixed $result, string $key, Closure $shape): array
    {
        if ($result instanceof BrokenPipe) {
            throw new RuntimeException("The $key could not be saved", 0, $result->exception);
        }
        if ($result instanceof InvalidInput || $result instanceof NotFound || $result instanceof NotAllowed) {
            return [$key => null, 'userErrors' => Shapes::userErrors($result)];
        }

        return [$key => $shape($result), 'userErrors' => []];
    }

    /**
     * A single thing's answer: its shape, or null when there is none; a use case that broke is a
     * GraphQL error.
     *
     * @template T of PropertyView|BillView|StatementView
     * @param T|NotFound|BrokenPipe $result
     * @param Closure(T): array<string, mixed> $shape
     * @return array<string, mixed>|null
     */
    private static function found(mixed $result, Closure $shape): ?array
    {
        if ($result instanceof BrokenPipe) {
            throw new RuntimeException('It could not be read', 0, $result->exception);
        }

        return $result instanceof NotFound ? null : $shape($result);
    }

    /**
     * Where a bill goes: a property (its id), or the owner's own (null, `personal: true`); exactly one.
     *
     * @param array<string, mixed> $input
     */
    private static function place(array $input): string|InvalidInput|null
    {
        $propertyId = Arguments::string($input, 'propertyId');
        $personal = Arguments::bool($input, 'personal') ?? false;
        if ($personal === ($propertyId !== null)) {
            return new InvalidInput(
                'INVALID_PLACE',
                ['input', 'propertyId'],
                'Give a property (propertyId) or personal: true, exactly one.',
            );
        }

        return $propertyId;
    }

    /** @param array<array-key, mixed> $args */
    private static function id(array $args): string
    {
        return is_string($args['id'] ?? null) ? $args['id'] : '';
    }
}
