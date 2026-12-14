<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\Month;
use App\Domain\RecurringBill;
use App\Domain\RecurringBills;
use RuntimeException;

/** The recurring bills in memory: for the application tests. A month made twice is refused, as the database refuses it. */
final readonly class InMemoryRecurringBills implements RecurringBills
{
    public function __construct(private InMemoryData $data)
    {
    }

    public function get(string $id): ?RecurringBill
    {
        return $this->data->recurring[$id] ?? null;
    }

    public function save(RecurringBill $recurring): void
    {
        $this->data->recurring[$recurring->id] = $recurring;
    }

    public function all(?string $propertyId = null): array
    {
        return array_values(array_filter(
            $this->data->recurring,
            static fn (RecurringBill $r): bool => $propertyId === null || $r->propertyId === $propertyId,
        ));
    }

    public function madeMonths(string $recurringId): array
    {
        return $this->data->made[$recurringId] ?? [];
    }

    public function made(string $recurringId, Month $month): void
    {
        if (in_array($month->asString(), $this->data->made[$recurringId] ?? [], true)) {
            throw new RuntimeException("The recurring bill made {$month->asString()} already");
        }
        $this->data->made[$recurringId][] = $month->asString();
    }
}
