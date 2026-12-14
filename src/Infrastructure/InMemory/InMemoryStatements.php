<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\Month;
use App\Domain\Statement;
use App\Domain\StatementPage;
use App\Domain\StatementQuery;
use App\Domain\Statements;
use RuntimeException;

/**
 * The statements in memory: for the application tests. A bill in two active statements, or two
 * active statements of a property's month, are refused, as the database refuses them.
 */
final readonly class InMemoryStatements implements Statements
{
    public function __construct(private InMemoryData $data)
    {
    }

    public function get(string $id): ?Statement
    {
        return $this->data->statements[$id] ?? null;
    }

    public function save(Statement $statement): void
    {
        if ($statement->isActive()) {
            foreach ($this->data->statements as $other) {
                if ($other->id === $statement->id || !$other->isActive()) {
                    continue;
                }
                if ($other->propertyId === $statement->propertyId && $other->month->equals($statement->month)) {
                    throw new RuntimeException('The property has an active statement for that month');
                }
                if (array_intersect($other->billIds(), $statement->billIds()) !== []) {
                    throw new RuntimeException('A bill is in another active statement');
                }
            }
        }
        $this->data->statements[$statement->id] = $statement;
    }

    public function delete(string $id): void
    {
        unset($this->data->statements[$id]);
    }

    public function activeFor(string $propertyId, Month $month): ?Statement
    {
        foreach ($this->data->statements as $statement) {
            if ($statement->isActive() && $statement->propertyId === $propertyId && $statement->month->equals($month)) {
                return $statement;
            }
        }

        return null;
    }

    public function holding(array $billIds): array
    {
        return $this->data->holding($billIds);
    }

    public function find(StatementQuery $query, int $first, int $offset): StatementPage
    {
        $found = array_values(array_filter(
            $this->data->statements,
            static fn (Statement $s): bool => ($query->propertyId === null || $s->propertyId === $query->propertyId)
                && ($query->status === null || $s->status === $query->status),
        ));
        usort($found, static fn (Statement $a, Statement $b): int => [$b->month->asString(), $b->id]
            <=> [$a->month->asString(), $a->id]);

        return new StatementPage(array_slice($found, $offset, $first), count($found) > $offset + $first, count($found));
    }

    public function all(): array
    {
        return array_values($this->data->statements);
    }
}
