<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * What a bill says: read by a parser, entered by hand, or corrected. Any field may be missing
 * (a bill not read yet). Amounts are whole units of the bill's currency.
 */
final readonly class BillFields
{
    /** The fields by name, as corrections and the API name them. */
    public const array NAMES = [
        'provider', 'type', 'number', 'issuedOn', 'period', 'dueOn', 'kind', 'total', 'amountToPay', 'balance',
        'currency',
    ];

    public function __construct(
        public ?string $provider = null,
        public ?BillType $type = null,
        public ?string $number = null,
        public ?Day $issuedOn = null,
        public ?Period $period = null,
        public ?Day $dueOn = null,
        public ?BillKind $kind = null,
        public ?int $total = null,
        public ?int $amountToPay = null,
        public ?int $balance = null,
        public string $currency = 'HUF',
    ) {
    }

    /**
     * Enough to count in a statement: its type, its usage period, and an amount.
     */
    public function isComplete(): bool
    {
        return $this->type !== null && $this->period !== null && ($this->total !== null || $this->amountToPay !== null);
    }

    /**
     * The fields missing for it to be complete, by name.
     *
     * @return list<string>
     */
    public function missing(): array
    {
        return array_values(array_filter([
            $this->type === null ? 'type' : null,
            $this->period === null ? 'period' : null,
            $this->total === null && $this->amountToPay === null ? 'total or amountToPay' : null,
        ], is_string(...)));
    }

    /**
     * These fields, with the named ones taken from the other (a correction, or a parser's reading
     * where nothing was corrected by hand).
     *
     * @param list<string> $names
     */
    public function takeFrom(self $other, array $names): self
    {
        $take = static fn (string $name): bool => in_array($name, $names, true);

        return new self(
            $take('provider') ? $other->provider : $this->provider,
            $take('type') ? $other->type : $this->type,
            $take('number') ? $other->number : $this->number,
            $take('issuedOn') ? $other->issuedOn : $this->issuedOn,
            $take('period') ? $other->period : $this->period,
            $take('dueOn') ? $other->dueOn : $this->dueOn,
            $take('kind') ? $other->kind : $this->kind,
            $take('total') ? $other->total : $this->total,
            $take('amountToPay') ? $other->amountToPay : $this->amountToPay,
            $take('balance') ? $other->balance : $this->balance,
            $take('currency') ? $other->currency : $this->currency,
        );
    }
}
