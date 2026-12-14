<?php

declare(strict_types=1);

namespace App\Application\Views;

use App\Domain\Bill;
use App\Domain\Bills;
use App\Domain\KnownIdentifier;
use App\Domain\NotAllowed;
use App\Domain\Properties;
use App\Domain\Property;
use App\Domain\PropertyMatcher;
use App\Domain\RecurringBills;
use App\Domain\Statement;
use App\Domain\Statements;
use App\Domain\StatementTotals;
use RuntimeException;

/** The answers of the use cases, made from the stores. */
final readonly class Views
{
    public function __construct(
        private Properties $properties,
        private Bills $bills,
        private Statements $statements,
        private RecurringBills $recurring,
    ) {
    }

    /** @throws RuntimeException */
    public function property(Property $property): PropertyView
    {
        $known = $this->properties->identifiers();
        $ambiguous = PropertyMatcher::ambiguous($known);
        $own = array_values(
            array_filter($known, static fn (KnownIdentifier $k): bool => $k->propertyId === $property->id),
        );

        return new PropertyView(
            $property,
            array_map(
                static fn (KnownIdentifier $k): IdentifierView => new IdentifierView(
                    $k->value,
                    $k->kind,
                    in_array($k->value, $ambiguous, true),
                ),
                $own,
            ),
            $this->recurring->all($property->id),
        );
    }

    /**
     * @param list<Bill> $bills
     * @return list<BillView>
     * @throws RuntimeException
     */
    public function bills(array $bills): array
    {
        $names = [];
        foreach ($this->properties->all() as $property) {
            $names[$property->id] = $property->name->asString();
        }
        $holding = $this->statements->holding(array_map(static fn (Bill $b): string => $b->id, $bills));

        return array_map(static function (Bill $bill) use ($names, $holding): BillView {
            $statement = $holding[$bill->id] ?? null;

            return new BillView(
                $bill,
                $bill->propertyId === null ? null : ($names[$bill->propertyId] ?? null),
                $statement === null ? null : new StatementRef($statement->id, $statement->month, $statement->status),
            );
        }, $bills);
    }

    /** @throws RuntimeException */
    public function bill(Bill $bill): BillView
    {
        return $this->bills([$bill])[0];
    }

    /** @throws RuntimeException */
    public function statement(Statement $statement): StatementView
    {
        $bills = $this->bills->some($statement->billIds());
        $totals = StatementTotals::of($statement, $bills);

        return new StatementView(
            $statement,
            $this->properties->get($statement->propertyId)?->name->asString(),
            $bills,
            $totals instanceof NotAllowed ? null : $totals,
        );
    }
}
