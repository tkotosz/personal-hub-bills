<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;

/**
 * Where statements are kept. The store enforces the two rules of statements: a bill is in at
 * most one active (not void) statement, and a property has at most one active statement a month.
 * Saving a statement that breaks one throws. It can be down: that throws too.
 */
interface Statements
{
    /** @throws RuntimeException */
    public function get(string $id): ?Statement;

    /**
     * Keeps a new statement or a changed one.
     *
     * @throws RuntimeException
     */
    public function save(Statement $statement): void;

    /** @throws RuntimeException */
    public function delete(string $id): void;

    /**
     * The active statement of a property for a month, if there is one.
     *
     * @throws RuntimeException
     */
    public function activeFor(string $propertyId, Month $month): ?Statement;

    /**
     * The active statements holding any of these bills, by bill id.
     *
     * @param list<string> $billIds
     * @return array<string, Statement>
     * @throws RuntimeException
     */
    public function holding(array $billIds): array;

    /** @throws RuntimeException */
    public function find(StatementQuery $query, int $first, int $offset): StatementPage;

    /**
     * Every statement, voided ones too, oldest first.
     *
     * @return list<Statement>
     * @throws RuntimeException
     */
    public function all(): array;
}
