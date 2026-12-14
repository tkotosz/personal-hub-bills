<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/**
 * A fixed monthly charge of a property (common cost, rent, a mortgage installment): each month
 * from its first to its last (or for good) it makes that month's bill. Its amount over time is
 * kept: a new amount applies from a month on.
 */
final readonly class RecurringBill
{
    /**
     * @param non-empty-string $id
     * @param non-empty-string $label
     * @param non-empty-list<RecurringAmount> $amounts the first from its first month, in order
     */
    public function __construct(
        public string $id,
        public string $propertyId,
        public string $label,
        public BillType $type,
        public array $amounts,
        public Month $firstMonth,
        public ?Month $lastMonth,
        public string $currency,
        public DateTimeImmutable $createdAt,
    ) {
    }

    /** The amount of a month: the latest one set from that month or before. */
    public function amountFor(Month $month): int
    {
        $amount = $this->amounts[0]->amount;
        foreach ($this->amounts as $from) {
            if (!$month->isBefore($from->from)) {
                $amount = $from->amount;
            }
        }

        return $amount;
    }

    /**
     * The months it makes a bill for, up to and including a month.
     *
     * @return list<Month>
     */
    public function monthsUntil(Month $until): array
    {
        $last = $this->lastMonth !== null && $this->lastMonth->isBefore($until) ? $this->lastMonth : $until;
        $months = [];
        for ($month = $this->firstMonth; !$last->isBefore($month); $month = $month->plus(1)) {
            $months[] = $month;
        }

        return $months;
    }

    /** A new amount from a month on; one set from that month before is replaced. */
    public function withAmount(Month $from, int $amount): self
    {
        $amounts = array_values(array_filter(
            $this->amounts,
            static fn (RecurringAmount $a): bool => !$a->from->equals($from),
        ));
        $amounts[] = new RecurringAmount($from, $amount);
        usort($amounts, static fn (RecurringAmount $a, RecurringAmount $b): int => $b->from->until($a->from));

        return $this->with($amounts, $this->lastMonth);
    }

    public function endingWith(Month $last): self
    {
        return $this->with($this->amounts, $last);
    }

    /** @param list<RecurringAmount> $amounts */
    private function with(array $amounts, ?Month $last): self
    {
        return new self(
            $this->id,
            $this->propertyId,
            $this->label,
            $this->type,
            $amounts === [] ? $this->amounts : $amounts,
            $this->firstMonth,
            $last,
            $this->currency,
            $this->createdAt,
        );
    }
}
