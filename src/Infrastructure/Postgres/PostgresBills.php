<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\Bill;
use App\Domain\BillPage;
use App\Domain\BillQuery;
use App\Domain\Bills;

/**
 * The bills in PostgreSQL (`migrations/001-bills.sql`). A document's hash is one bill's, and a
 * recurring bill's month one bill (unique indexes); a bill in an active statement cannot be
 * deleted (the statement's row refers to it).
 */
final readonly class PostgresBills implements Bills
{
    public function __construct(private Database $database)
    {
    }

    public function get(string $id): ?Bill
    {
        if (!Database::isUuid($id)) {
            return null;
        }

        return $this->one('SELECT ' . BillRows::select() . ' FROM bills WHERE id = ?', [$id]);
    }

    public function withHash(string $sha256): ?Bill
    {
        return $this->one('SELECT ' . BillRows::select() . ' FROM bills WHERE document_sha256 = ?', [$sha256]);
    }

    public function withNumber(string $provider, string $number): ?Bill
    {
        return $this->one(
            'SELECT ' . BillRows::select() . ' FROM bills WHERE number = ? AND lower(provider) = lower(?) '
            . 'ORDER BY created_at, id LIMIT 1',
            [$number, $provider],
        );
    }

    public function save(Bill $bill): void
    {
        $columns = explode(', ', BillRows::COLUMNS);
        $updates = implode(', ', array_map(
            static fn (string $c): string => "$c = EXCLUDED.$c",
            array_filter($columns, static fn (string $c): bool => $c !== 'id' && $c !== 'created_at'),
        ));
        $this->database->execute(
            'INSERT INTO bills (' . BillRows::COLUMNS . ') VALUES ('
            . 'CAST(? AS uuid), ?, ?, CAST(? AS uuid), ?, ?, ?, CAST(? AS date), CAST(? AS date), CAST(? AS date), '
            . 'CAST(? AS date), ?, ?, ?, ?, ?, CAST(? AS jsonb), ?, ?, ?, ?, ?, ?, ?, ?, CAST(? AS uuid), ?, '
            . "CAST(? AS jsonb), ?, ?, ?, ?, CAST(? AS boolean)) ON CONFLICT (id) DO UPDATE SET $updates",
            BillRows::values($bill),
        );
    }

    public function delete(string $id): void
    {
        if (!Database::isUuid($id)) {
            return;
        }
        $this->database->transaction(function () use ($id): void {
            $this->database->execute('DELETE FROM statement_bills WHERE bill_id = ? AND NOT active', [$id]);
            $this->database->execute('DELETE FROM bills WHERE id = ?', [$id]);
        });
    }

    public function find(BillQuery $query, int $first, int $offset): BillPage
    {
        $where = [];
        $values = [];
        if ($query->propertyId !== null) {
            if (!Database::isUuid($query->propertyId)) {
                return new BillPage([], false, 0);
            }
            $where[] = 'property_id = ?';
            $values[] = $query->propertyId;
        }
        if ($query->state !== null) {
            $where[] = 'state = ?';
            $values[] = $query->state->value;
        }
        if ($query->type !== null) {
            $where[] = 'type = ?';
            $values[] = $query->type->value;
        }
        if ($query->provider !== null) {
            $where[] = 'lower(provider) = lower(?)';
            $values[] = $query->provider;
        }
        if ($query->periodFrom !== null) {
            $where[] = 'period_to >= CAST(? AS date)';
            $values[] = $query->periodFrom->asString();
        }
        if ($query->periodTo !== null) {
            $where[] = 'period_from <= CAST(? AS date)';
            $values[] = $query->periodTo->asString();
        }
        if ($query->personal !== null) {
            $where[] = $query->personal ? 'personal' : 'NOT personal';
        }
        if ($query->inStatement !== null) {
            $where[] = ($query->inStatement ? '' : 'handled_outside_at IS NULL AND NOT personal AND NOT ')
                . 'EXISTS (SELECT 1 FROM statement_bills s WHERE s.bill_id = bills.id AND s.active)';
        }
        $filter = $where === [] ? '' : ' WHERE ' . implode(' AND ', $where);
        $rows = $this->database->rows(
            'SELECT ' . BillRows::select() . " FROM bills$filter "
            . 'ORDER BY period_from DESC NULLS LAST, id DESC LIMIT ' . max(0, $first) . ' OFFSET ' . max(0, $offset),
            $values,
        );
        $total = $this->database->rows("SELECT COUNT(*) AS count FROM bills$filter", $values);
        $count = Database::int($total[0] ?? [], 'count') ?? 0;

        return new BillPage(array_map(BillRows::bill(...), $rows), $offset + $first < $count, $count);
    }

    public function some(array $ids): array
    {
        $ids = array_values(array_filter($ids, Database::isUuid(...)));
        if ($ids === []) {
            return [];
        }
        $marks = implode(', ', array_fill(0, count($ids), 'CAST(? AS uuid)'));
        $some = [];
        $rows = $this->database->rows('SELECT ' . BillRows::select() . " FROM bills WHERE id IN ($marks)", $ids);
        foreach ($rows as $row) {
            $bill = BillRows::bill($row);
            $some[$bill->id] = $bill;
        }
        $ordered = [];
        foreach ($ids as $id) {
            if (isset($some[$id])) {
                $ordered[$id] = $some[$id];
            }
        }

        return $ordered;
    }

    public function all(): array
    {
        return array_map(
            BillRows::bill(...),
            $this->database->rows('SELECT ' . BillRows::select() . ' FROM bills ORDER BY created_at, id'),
        );
    }

    public function ofRecurring(string $recurringId): array
    {
        if (!Database::isUuid($recurringId)) {
            return [];
        }

        return array_map(
            BillRows::bill(...),
            $this->database->rows(
                'SELECT ' . BillRows::select() . ' FROM bills WHERE recurring_id = ? ORDER BY recurring_month',
                [$recurringId],
            ),
        );
    }

    /** @param list<mixed> $values */
    private function one(string $sql, array $values): ?Bill
    {
        $rows = $this->database->rows($sql, $values);

        return $rows === [] ? null : BillRows::bill($rows[0]);
    }
}
