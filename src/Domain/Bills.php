<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;

/**
 * Where bills are kept. A document's content hash is one bill's only, and a recurring bill makes
 * one bill a month: the store refuses another (that throws). It can be down: that throws.
 */
interface Bills
{
    /** @throws RuntimeException */
    public function get(string $id): ?Bill;

    /** @throws RuntimeException */
    public function withHash(string $sha256): ?Bill;

    /**
     * The bill a provider numbered so (the provider's name case ignored), or null.
     *
     * @throws RuntimeException
     */
    public function withNumber(string $provider, string $number): ?Bill;

    /**
     * Keeps a new bill or a changed one.
     *
     * @throws RuntimeException
     */
    public function save(Bill $bill): void;

    /**
     * Deletes a bill; a void statement that held it no longer does. One in an active statement is
     * refused by the store: that throws.
     *
     * @throws RuntimeException
     */
    public function delete(string $id): void;

    /**
     * Bills the query asks for, the latest usage period first (bills without one last), from an
     * offset.
     *
     * @throws RuntimeException
     */
    public function find(BillQuery $query, int $first, int $offset): BillPage;

    /**
     * The bills with these ids, by id (ids with no bill left out).
     *
     * @param list<string> $ids
     * @return array<string, Bill>
     * @throws RuntimeException
     */
    public function some(array $ids): array;

    /**
     * Every bill, oldest first.
     *
     * @return list<Bill>
     * @throws RuntimeException
     */
    public function all(): array;

    /**
     * The bills a recurring bill made.
     *
     * @return list<Bill>
     * @throws RuntimeException
     */
    public function ofRecurring(string $recurringId): array;
}
