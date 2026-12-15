<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\Bill;
use App\Domain\BillPage;
use App\Domain\BillQuery;
use App\Domain\Bills;
use App\Domain\StatementBill;
use RuntimeException;

/** The bills in memory: for the application tests. A document's hash taken is refused, as the database refuses it. */
final readonly class InMemoryBills implements Bills
{
    public function __construct(private InMemoryData $data)
    {
    }

    public function get(string $id): ?Bill
    {
        return $this->data->bills[$id] ?? null;
    }

    public function withHash(string $sha256): ?Bill
    {
        foreach ($this->data->bills as $bill) {
            if ($bill->document?->sha256 === $sha256) {
                return $bill;
            }
        }

        return null;
    }

    public function withNumber(string $provider, string $number): ?Bill
    {
        foreach ($this->data->bills as $bill) {
            if (
                $bill->fields->number === $number
                && mb_strtolower($bill->fields->provider ?? '') === mb_strtolower($provider)
            ) {
                return $bill;
            }
        }

        return null;
    }

    public function save(Bill $bill): void
    {
        $taken = $bill->document === null ? null : $this->withHash($bill->document->sha256);
        if ($taken !== null && $taken->id !== $bill->id) {
            throw new RuntimeException('Another bill has that document');
        }
        $this->data->bills[$bill->id] = $bill;
    }

    public function delete(string $id): void
    {
        if ($this->data->holding([$id]) !== []) {
            throw new RuntimeException('The bill is in a statement');
        }
        // a void statement lets the bill go, as the database's does
        foreach ($this->data->statements as $statementId => $statement) {
            if (in_array($id, $statement->billIds(), true)) {
                $this->data->statements[$statementId] = $statement->changed(
                    array_values(array_filter(
                        $statement->bills,
                        static fn (StatementBill $b): bool => $b->billId !== $id,
                    )),
                    $statement->lines,
                    $statement->message,
                );
            }
        }
        unset($this->data->bills[$id]);
    }

    public function find(BillQuery $query, int $first, int $offset): BillPage
    {
        $held = $this->data->holding(array_keys($this->data->bills));
        $found = array_values(array_filter(
            $this->data->bills,
            static fn (Bill $b): bool => self::wanted($b, $query, isset($held[$b->id])),
        ));
        usort($found, static fn (Bill $a, Bill $b): int => [$b->fields->period?->from->iso ?? '', $b->id]
            <=> [$a->fields->period?->from->iso ?? '', $a->id]);

        return new BillPage(array_slice($found, $offset, $first), count($found) > $offset + $first, count($found));
    }

    public function some(array $ids): array
    {
        $some = [];
        foreach ($ids as $id) {
            if (isset($this->data->bills[$id])) {
                $some[$id] = $this->data->bills[$id];
            }
        }

        return $some;
    }

    public function all(): array
    {
        return array_values($this->data->bills);
    }

    public function ofRecurring(string $recurringId): array
    {
        return array_values(array_filter(
            $this->data->bills,
            static fn (Bill $b): bool => $b->recurringId === $recurringId,
        ));
    }

    private static function wanted(Bill $bill, BillQuery $q, bool $held): bool
    {
        $period = $bill->fields->period;

        return ($q->propertyId === null || $bill->propertyId === $q->propertyId)
            && ($q->state === null || $bill->state === $q->state)
            && ($q->type === null || $bill->fields->type === $q->type)
            && ($q->provider === null || mb_strtolower($bill->fields->provider ?? '') === mb_strtolower($q->provider))
            && ($q->periodFrom === null || ($period !== null && $period->to->compare($q->periodFrom) >= 0))
            && ($q->periodTo === null || ($period !== null && $period->from->compare($q->periodTo) <= 0))
            && ($q->inStatement === null
                || ($q->inStatement ? $held : !$held && $bill->handledOutside === null && !$bill->personal))
            && ($q->personal === null || $bill->personal === $q->personal);
    }
}
