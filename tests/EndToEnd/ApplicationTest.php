<?php

declare(strict_types=1);

namespace App\Tests\EndToEnd;

use App\Infrastructure\InMemory\InMemoryFiles;
use App\Tests\Support\MadeUpBills;
use App\Tests\TestContainer;
use PHPUnit\Framework\TestCase;
use Turnout\Kernel;
use Turnout\Testing\Requests;
use Turnout\Testing\Responses;

use function Safe\json_encode;

/**
 * End to end, a few on purpose: the service booted as `public/index.php` boots it, its middleware
 * included, on the test container's stores and stand-ins (the in-memory files, pdftotext reading
 * the made-up bills' text); the contract's endpoints answered, and a property made, a bill
 * imported and a statement drafted through GraphQL as Claude's tools do. The rules are the
 * features', the answers the port tests'.
 */
final class ApplicationTest extends TestCase
{
    public function testTheContractsEndpointsAnswer(): void
    {
        $kernel = TestContainer::kernel();

        $health = $kernel->handle(Requests::get('/health'));
        $metrics = (string) $kernel->handle(Requests::get('/metrics'))->getBody();
        $tools = $kernel->handle(Requests::get('/mcp-tools/admin.graphql'));

        self::assertSame(['status' => 'ok', 'checks' => ['database' => 'ok']], Responses::json($health));
        self::assertStringContainsString("bills_outbox_pending 0\n", $metrics);
        self::assertStringContainsString("bills_bills{state=\"UNASSIGNED\"} 0\n", $metrics);
        self::assertStringContainsString("bills_statements{status=\"DRAFT\"} 0\n", $metrics);
        self::assertSame('application/graphql; charset=utf-8', $tools->getHeaderLine('content-type'));
        self::assertStringContainsString('@mcpTool(name: "bills_import"', (string) $tools->getBody());
        self::assertNotSame('', $health->getHeaderLine('x-correlation-id'), 'the middleware ran');
    }

    public function testABillImportedAndChargedInAStatement(): void
    {
        $kernel = TestContainer::kernel();
        $property = self::data($kernel, 'mutation { createProperty(input: {name: "Flat A", address: {postcode: "6720", '
            . 'city: "Sampletown", street: "Example utca", number: "12", floorDoor: "2/5"}}) { property { id } } }');
        $kernel->container()->get(InMemoryFiles::class)->drop('water.pdf', MadeUpBills::make('water', [
            'place of use address' => '6720 Sampletown, Example utca 12. 2/5',
            'period' => '2026-10-01 - 2026-10-31',
            'total' => '3175',
        ]));

        $imported = self::data($kernel, 'mutation { importBills { bills { id state propertyName total } } }');
        $bill = self::at($imported, 'importBills', 'bills', 0);
        $draft = self::data(
            $kernel,
            'mutation($p: ID!, $b: ID!) { createStatement(input: {propertyId: $p, month: "2026-11", '
            . 'bills: [{billId: $b}]}) { statement { status total } userErrors { code } } }',
            ['p' => self::at($property, 'createProperty', 'property', 'id'), 'b' => self::at($bill, 'id')],
        );

        self::assertSame(
            ['state' => 'PARSED', 'propertyName' => 'Flat A', 'total' => 3175],
            array_diff_key(is_array($bill) ? $bill : [], ['id' => true]),
        );
        self::assertSame(
            ['createStatement' => ['statement' => ['status' => 'DRAFT', 'total' => 3175], 'userErrors' => []]],
            $draft,
        );
    }

    /**
     * @param array<string, mixed> $variables
     * @return array<string, mixed>
     */
    private static function data(Kernel $kernel, string $query, array $variables = []): array
    {
        $json = Responses::json(
            $kernel->handle(Requests::json('/graphql/admin', ['query' => $query, 'variables' => $variables])),
        );
        self::assertIsArray($json);
        self::assertArrayNotHasKey('errors', $json, json_encode($json));
        $data = $json['data'] ?? null;
        self::assertIsArray($data);

        return array_combine(array_map(strval(...), array_keys($data)), $data);
    }

    /** A value deep in an answer. */
    private static function at(mixed $data, string|int ...$path): mixed
    {
        foreach ($path as $key) {
            $data = is_array($data) ? $data[$key] ?? null : null;
        }

        return $data;
    }
}
