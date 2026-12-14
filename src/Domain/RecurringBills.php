<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;

/** Where recurring bills are kept. It can be down: that throws. */
interface RecurringBills
{
    /** @throws RuntimeException */
    public function get(string $id): ?RecurringBill;

    /** @throws RuntimeException */
    public function save(RecurringBill $recurring): void;

    /**
     * Every recurring bill, of a property when one is given.
     *
     * @return list<RecurringBill>
     * @throws RuntimeException
     */
    public function all(?string $propertyId = null): array;

    /**
     * The months a recurring bill has made a bill for (deleted bills too: a month is made once).
     *
     * @return list<string> `YYYY-MM`
     * @throws RuntimeException
     */
    public function madeMonths(string $recurringId): array;

    /**
     * Records that a recurring bill made its bill of a month. A month made already is refused by
     * the store: that throws.
     *
     * @throws RuntimeException
     */
    public function made(string $recurringId, Month $month): void;
}
