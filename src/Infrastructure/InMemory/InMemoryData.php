<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\Bill;
use App\Domain\KnownIdentifier;
use App\Domain\PersonalIdentifier;
use App\Domain\Property;
use App\Domain\RecurringBill;
use App\Domain\Statement;

/**
 * What the in-memory stores keep, shared by them (a bill's statement, a transaction over all of
 * them): for the application tests.
 */
final class InMemoryData
{
    /** @var array<string, Property> */
    public array $properties = [];

    /** @var list<KnownIdentifier> */
    public array $identifiers = [];

    /** @var array<string, PersonalIdentifier> the numbers learned from the owner's own bills, by value */
    public array $personalIdentifiers = [];

    /** @var array<string, Bill> */
    public array $bills = [];

    /** @var array<string, RecurringBill> */
    public array $recurring = [];

    /** @var array<string, list<string>> months made, by recurring bill id */
    public array $made = [];

    /** @var array<string, Statement> */
    public array $statements = [];

    /**
     * The active statements holding any of these bills, by bill id.
     *
     * @param list<string> $billIds
     * @return array<string, Statement>
     */
    public function holding(array $billIds): array
    {
        $holding = [];
        foreach ($this->statements as $statement) {
            if (!$statement->isActive()) {
                continue;
            }
            foreach (array_intersect($statement->billIds(), $billIds) as $billId) {
                $holding[$billId] = $statement;
            }
        }

        return $holding;
    }
}
