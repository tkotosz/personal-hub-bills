<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\Charge;
use App\Domain\Month;
use App\Domain\ShareLink;
use App\Domain\Statement;
use App\Domain\StatementBill;
use App\Domain\StatementLine;
use App\Domain\StatementPage;
use App\Domain\StatementQuery;
use App\Domain\Statements;
use App\Domain\StatementStatus;
use RuntimeException;
use Safe\Exceptions\JsonException;

use function Safe\json_decode;
use function Safe\json_encode;

/**
 * The statements and their bills in PostgreSQL (`migrations/001-bills.sql`). The database
 * enforces their rules with two partial unique indexes: a bill in one active statement, one active
 * statement a property's month.
 */
final readonly class PostgresStatements implements Statements
{
    public function __construct(private Database $database)
    {
    }

    public function get(string $id): ?Statement
    {
        if (!Database::isUuid($id)) {
            return null;
        }

        return $this->load('WHERE id = ?', [$id])[0] ?? null;
    }

    public function save(Statement $statement): void
    {
        $this->database->transaction(function () use ($statement): void {
            $this->database->execute(
                'INSERT INTO statements (id, property_id, month, status, lines, message, created_at, sent_at, paid_at, '
                . 'voided_at, share_url, share_file_id, share_path, share_expires_at) '
                . 'VALUES (?, ?, ?, ?, CAST(? AS jsonb), ?, ?, ?, ?, ?, ?, ?, ?, ?) ON CONFLICT (id) DO UPDATE SET '
                . 'status = EXCLUDED.status, lines = EXCLUDED.lines, message = EXCLUDED.message, '
                . 'sent_at = EXCLUDED.sent_at, paid_at = EXCLUDED.paid_at, voided_at = EXCLUDED.voided_at, '
                . 'share_url = EXCLUDED.share_url, share_file_id = EXCLUDED.share_file_id, '
                . 'share_path = EXCLUDED.share_path, share_expires_at = EXCLUDED.share_expires_at',
                [
                    $statement->id,
                    $statement->propertyId,
                    $statement->month->asString(),
                    $statement->status->value,
                    json_encode(array_map(
                        static fn (StatementLine $l): array => ['label' => $l->label, 'amount' => $l->amount],
                        $statement->lines,
                    )),
                    $statement->message,
                    Database::written($statement->createdAt),
                    Database::written($statement->sentAt),
                    Database::written($statement->paidAt),
                    Database::written($statement->voidedAt),
                    $statement->share?->url,
                    $statement->share?->fileId,
                    $statement->share?->path,
                    Database::written($statement->share?->expiresAt),
                ],
            );
            $this->database->execute('DELETE FROM statement_bills WHERE statement_id = ?', [$statement->id]);
            foreach ($statement->bills as $position => $bill) {
                $this->database->execute(
                    'INSERT INTO statement_bills (statement_id, bill_id, charge, position, active) '
                    . 'VALUES (?, ?, ?, ?, ?)',
                    [
                        $statement->id,
                        $bill->billId,
                        $bill->charge->value,
                        $position,
                        $statement->isActive() ? 'true' : 'false',
                    ],
                );
            }
        });
    }

    public function delete(string $id): void
    {
        if (Database::isUuid($id)) {
            $this->database->execute('DELETE FROM statements WHERE id = ?', [$id]);
        }
    }

    public function activeFor(string $propertyId, Month $month): ?Statement
    {
        if (!Database::isUuid($propertyId)) {
            return null;
        }

        return $this->load(
            "WHERE property_id = ? AND month = ? AND status <> 'VOID'",
            [$propertyId, $month->asString()],
        )[0]
            ?? null;
    }

    public function holding(array $billIds): array
    {
        $ids = array_values(array_filter($billIds, Database::isUuid(...)));
        if ($ids === []) {
            return [];
        }
        $marks = implode(', ', array_fill(0, count($ids), 'CAST(? AS uuid)'));
        $rows = $this->database->rows(
            "SELECT bill_id, statement_id FROM statement_bills WHERE active AND bill_id IN ($marks)",
            $ids,
        );
        $statements = [];
        foreach (
            $this->load(
                "WHERE id IN (SELECT statement_id FROM statement_bills WHERE active AND bill_id IN ($marks))",
                $ids,
            ) as $statement
        ) {
            $statements[$statement->id] = $statement;
        }
        $holding = [];
        foreach ($rows as $row) {
            $statement = $statements[Database::id($row, 'statement_id')] ?? null;
            if ($statement !== null) {
                $holding[Database::id($row, 'bill_id')] = $statement;
            }
        }

        return $holding;
    }

    public function find(StatementQuery $query, int $first, int $offset): StatementPage
    {
        $where = [];
        $values = [];
        if ($query->propertyId !== null) {
            if (!Database::isUuid($query->propertyId)) {
                return new StatementPage([], false, 0);
            }
            $where[] = 'property_id = ?';
            $values[] = $query->propertyId;
        }
        if ($query->status !== null) {
            $where[] = 'status = ?';
            $values[] = $query->status->value;
        }
        $filter = $where === [] ? '' : 'WHERE ' . implode(' AND ', $where);
        $statements = $this->load(
            "$filter ORDER BY month DESC, id DESC LIMIT " . max(0, $first) . ' OFFSET ' . max(0, $offset),
            $values,
        );
        $total = $this->database->rows("SELECT COUNT(*) AS count FROM statements $filter", $values);
        $count = Database::int($total[0] ?? [], 'count') ?? 0;

        return new StatementPage($statements, $offset + $first < $count, $count);
    }

    public function all(): array
    {
        return $this->load('ORDER BY created_at, id', []);
    }

    /**
     * Statements selected by the rest of a query, with their bills.
     *
     * @param list<mixed> $values
     * @return list<Statement>
     */
    private function load(string $rest, array $values): array
    {
        $rows = $this->database->rows(
            'SELECT id, property_id, month, status, lines::text AS lines, message, share_url, share_file_id, '
            . 'share_path, ' . Database::timeColumn('created_at') . ', ' . Database::timeColumn('sent_at') . ', '
            . Database::timeColumn('paid_at') . ', ' . Database::timeColumn('voided_at') . ', '
            . Database::timeColumn('share_expires_at') . " FROM statements $rest",
            $values,
        );
        if ($rows === []) {
            return [];
        }
        $ids = array_map(static fn (array $row): string => Database::id($row), $rows);
        $marks = implode(', ', array_fill(0, count($ids), 'CAST(? AS uuid)'));
        $bills = [];
        foreach (
            $this->database->rows(
                "SELECT statement_id, bill_id, charge FROM statement_bills WHERE statement_id IN ($marks) "
                . 'ORDER BY position',
                $ids,
            ) as $row
        ) {
            $charge = Charge::tryFrom(Database::string($row, 'charge') ?? '')
                ?? throw new RuntimeException('A stored statement bill has no charge');
            $bills[Database::id($row, 'statement_id')][] = new StatementBill(Database::id($row, 'bill_id'), $charge);
        }

        return array_map(
            static fn (array $row): Statement => self::statement($row, $bills[Database::id($row)] ?? []),
            $rows,
        );
    }

    /**
     * @param array<string, mixed> $row
     * @param list<StatementBill> $bills
     */
    private static function statement(array $row, array $bills): Statement
    {
        $url = Database::string($row, 'share_url');
        $fileId = Database::string($row, 'share_file_id');

        return new Statement(
            Database::id($row),
            Database::id($row, 'property_id'),
            Month::from(
                Database::string($row, 'month') ?? '',
            ) ?? throw new RuntimeException('A stored statement has no month'),
            StatementStatus::tryFrom(Database::string($row, 'status') ?? '')
                ?? throw new RuntimeException('A stored statement has no status'),
            $bills,
            self::lines(Database::string($row, 'lines') ?? '[]'),
            Database::string($row, 'message'),
            Database::time($row['created_at'] ?? null) ?? throw new RuntimeException('A stored statement has no time'),
            Database::time($row['sent_at'] ?? null),
            Database::time($row['paid_at'] ?? null),
            Database::time($row['voided_at'] ?? null),
            $url === null || $url === '' || $fileId === null || $fileId === ''
                ? null
                : new ShareLink(
                    $url,
                    $fileId,
                    Database::string($row, 'share_path') ?? '',
                    Database::time($row['share_expires_at'] ?? null),
                ),
        );
    }

    /** @return list<StatementLine> */
    private static function lines(string $json): array
    {
        try {
            $decoded = json_decode($json, true);
        } catch (JsonException $exception) {
            throw new RuntimeException('A stored statement has broken lines', 0, $exception);
        }
        $lines = [];
        foreach (is_array($decoded) ? $decoded : [] as $entry) {
            $line = is_array($entry) && is_string($entry['label'] ?? null) && is_int($entry['amount'] ?? null)
                ? StatementLine::from($entry['label'], $entry['amount'])
                : null;
            if (!$line instanceof StatementLine) {
                throw new RuntimeException('A stored statement has a line that is none');
            }
            $lines[] = $line;
        }

        return $lines;
    }
}
