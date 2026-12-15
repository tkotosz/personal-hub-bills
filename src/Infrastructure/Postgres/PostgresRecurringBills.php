<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\BillType;
use App\Domain\Frequency;
use App\Domain\Month;
use App\Domain\RecurringAmount;
use App\Domain\RecurringBill;
use App\Domain\RecurringBills;
use RuntimeException;
use Safe\Exceptions\JsonException;

use function Safe\json_decode;
use function Safe\json_encode;

/** The recurring bills and the months they made, in PostgreSQL (`migrations/001-bills.sql`, `003-own-costs.sql`). */
final readonly class PostgresRecurringBills implements RecurringBills
{
    public function __construct(private Database $database)
    {
    }

    public function get(string $id): ?RecurringBill
    {
        if (!Database::isUuid($id)) {
            return null;
        }
        $rows = $this->database->rows('SELECT ' . self::select() . ' FROM recurring_bills WHERE id = ?', [$id]);

        return $rows === [] ? null : self::recurring($rows[0]);
    }

    public function save(RecurringBill $recurring): void
    {
        $this->database->execute(
            'INSERT INTO recurring_bills (id, property_id, label, type, amounts, first_month, last_month, currency, '
            . 'created_at, frequency) VALUES (?, ?, ?, ?, CAST(? AS jsonb), ?, ?, ?, ?, ?) '
            . 'ON CONFLICT (id) DO UPDATE SET '
            . 'label = EXCLUDED.label, type = EXCLUDED.type, amounts = EXCLUDED.amounts, '
            . 'last_month = EXCLUDED.last_month',
            [
                $recurring->id,
                $recurring->propertyId,
                $recurring->label,
                $recurring->type->value,
                json_encode(array_map(
                    static fn (RecurringAmount $a): array => ['from' => $a->from->asString(), 'amount' => $a->amount],
                    $recurring->amounts,
                )),
                $recurring->firstMonth->asString(),
                $recurring->lastMonth?->asString(),
                $recurring->currency,
                Database::written($recurring->createdAt),
                $recurring->frequency->value,
            ],
        );
    }

    public function all(?string $propertyId = null): array
    {
        if ($propertyId !== null && !Database::isUuid($propertyId)) {
            return [];
        }

        return array_map(self::recurring(...), $this->database->rows(
            'SELECT ' . self::select() . ' FROM recurring_bills'
            . ($propertyId === null ? '' : ' WHERE property_id = ?') . ' ORDER BY created_at, id',
            $propertyId === null ? [] : [$propertyId],
        ));
    }

    public function madeMonths(string $recurringId): array
    {
        if (!Database::isUuid($recurringId)) {
            return [];
        }

        return array_values(array_filter(array_map(
            static fn (array $row): ?string => Database::string($row, 'month'),
            $this->database->rows(
                'SELECT month FROM recurring_months WHERE recurring_id = ? ORDER BY month',
                [$recurringId],
            ),
        ), is_string(...)));
    }

    public function made(string $recurringId, Month $month): void
    {
        $this->database->execute(
            'INSERT INTO recurring_months (recurring_id, month) VALUES (?, ?)',
            [$recurringId, $month->asString()],
        );
    }

    private static function select(): string
    {
        return 'id, property_id, label, type, amounts::text AS amounts, first_month, last_month, currency, frequency, '
            . Database::timeColumn('created_at');
    }

    /** @param array<string, mixed> $row */
    private static function recurring(array $row): RecurringBill
    {
        try {
            $decoded = json_decode(Database::string($row, 'amounts') ?? '[]', true);
        } catch (JsonException $exception) {
            throw new RuntimeException('A stored recurring bill has broken amounts', 0, $exception);
        }
        $amounts = [];
        foreach (is_array($decoded) ? $decoded : [] as $entry) {
            $from = is_array($entry) && is_string($entry['from'] ?? null) ? Month::from($entry['from']) : null;
            $amount = is_array($entry) && is_int($entry['amount'] ?? null) ? $entry['amount'] : null;
            if ($from === null || $amount === null) {
                throw new RuntimeException('A stored recurring bill has an amount that is none');
            }
            $amounts[] = new RecurringAmount($from, $amount);
        }
        $label = Database::string($row, 'label') ?? '';
        $last = Database::string($row, 'last_month');
        if ($amounts === [] || $label === '') {
            throw new RuntimeException('A stored recurring bill is not complete');
        }

        return new RecurringBill(
            Database::id($row),
            Database::string($row, 'property_id'),
            $label,
            BillType::tryFrom(Database::string($row, 'type') ?? '') ?? throw new RuntimeException(
                'A stored recurring bill has no type',
            ),
            $amounts,
            Month::from(Database::string($row, 'first_month') ?? '') ?? throw new RuntimeException(
                'A stored recurring bill has no first month',
            ),
            $last === null ? null : Month::from($last),
            Database::string($row, 'currency') ?? 'HUF',
            Database::time($row['created_at'] ?? null) ?? throw new RuntimeException(
                'A stored recurring bill has no time',
            ),
            Frequency::tryFrom(Database::string($row, 'frequency') ?? '') ?? throw new RuntimeException(
                'A stored recurring bill has no frequency',
            ),
        );
    }
}
