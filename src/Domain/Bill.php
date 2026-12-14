<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/**
 * One document from a provider, or one bill entered by hand or made by a recurring bill: its
 * property (none while unassigned), what it says, the numbers and the place-of-use address found
 * on it, its document, and its state. Fields corrected by hand are listed in `corrected`: a later
 * reading keeps them.
 */
final readonly class Bill
{
    /**
     * @param non-empty-string $id
     * @param list<FoundNumber> $numbers
     * @param list<string> $corrected the names of the fields corrected by hand (BillFields::NAMES)
     */
    public function __construct(
        public string $id,
        public BillOrigin $origin,
        public BillState $state,
        public ?string $propertyId,
        public BillFields $fields,
        public array $numbers,
        public ?string $placeAddress,
        public ?Document $document,
        public ?string $reason,
        public ?string $parser,
        public ?string $label,
        public ?string $recurringId,
        public ?Month $recurringMonth,
        public array $corrected,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
        public ?HandledOutside $handledOutside = null,
    ) {
    }

    /** Marked as passed on outside the hub: no statement takes it. */
    public function handledOutside(HandledOutside $handled): self
    {
        return $this->copy($handled, $handled->at);
    }

    /** Back among the bills to pass on. */
    public function backInTheHub(DateTimeImmutable $at): self
    {
        return $this->copy(null, $at);
    }

    private function copy(?HandledOutside $handled, DateTimeImmutable $at): self
    {
        return new self(
            $this->id,
            $this->origin,
            $this->state,
            $this->propertyId,
            $this->fields,
            $this->numbers,
            $this->placeAddress,
            $this->document,
            $this->reason,
            $this->parser,
            $this->label,
            $this->recurringId,
            $this->recurringMonth,
            $this->corrected,
            $this->createdAt,
            $at,
            $handled,
        );
    }

    /** The amount a statement charges of it, or null when the bill does not have it. */
    public function amount(Charge $charge): ?int
    {
        return $charge === Charge::Total ? $this->fields->total : $this->fields->amountToPay;
    }

    /** @return list<FoundNumber> the numbers that identify the place of use */
    public function placeNumbers(): array
    {
        return array_values(
            array_filter($this->numbers, static fn (FoundNumber $n): bool => $n->kind->identifiesPlace()),
        );
    }

    /**
     * The numbers and the place-of-use address found on it (read again).
     *
     * @param list<FoundNumber> $numbers
     */
    public function identified(array $numbers, ?string $placeAddress): self
    {
        return new self(
            $this->id,
            $this->origin,
            $this->state,
            $this->propertyId,
            $this->fields,
            $numbers,
            $placeAddress,
            $this->document,
            $this->reason,
            $this->parser,
            $this->label,
            $this->recurringId,
            $this->recurringMonth,
            $this->corrected,
            $this->createdAt,
            $this->updatedAt,
            $this->handledOutside,
        );
    }

    public function assignedTo(string $propertyId, DateTimeImmutable $at): self
    {
        return $this->with(propertyId: $propertyId, updatedAt: $at);
    }

    public function withDocument(Document $document, DateTimeImmutable $at): self
    {
        return $this->with(document: $document, updatedAt: $at);
    }

    /**
     * What a parser read (or could not read: null fields and the reason), the fields corrected by
     * hand kept. With a property, it is `PARSED` when the fields are complete, else `UNREADABLE`;
     * without one, `UNASSIGNED`.
     */
    public function read(BillFields $read, ?string $reason, ?string $parser, DateTimeImmutable $at): self
    {
        $fields = $read->takeFrom($this->fields, $this->corrected);

        return $this->with(fields: $fields, parser: $parser, updatedAt: $at)->settled($reason);
    }

    /**
     * Fields corrected by hand (marked so), then its state settled again: an unreadable bill whose
     * fields are now complete is `PARSED`.
     *
     * @param list<string> $names
     */
    public function corrected(BillFields $correction, array $names, DateTimeImmutable $at): self
    {
        $corrected = array_values(array_unique([...$this->corrected, ...$names]));

        return $this->with(fields: $this->fields->takeFrom($correction, $names), corrected: $corrected, updatedAt: $at)
            ->settled($this->state === BillState::Parsed ? null : $this->reason);
    }

    /** Its state from its property and fields; the reason kept when it is not parsed. */
    private function settled(?string $reason): self
    {
        if ($this->propertyId === null) {
            return $this->with(state: BillState::Unassigned, reason: $reason ?? 'No property found for it');
        }
        if ($this->fields->isComplete()) {
            return $this->with(state: BillState::Parsed, reason: null);
        }

        return $this->with(
            state: BillState::Unreadable,
            reason: $reason ?? 'Missing: ' . implode(', ', $this->fields->missing()),
        );
    }

    /** @param list<string>|null $corrected */
    private function with(
        ?BillState $state = null,
        ?string $propertyId = null,
        ?BillFields $fields = null,
        ?Document $document = null,
        ?string $reason = null,
        ?string $parser = null,
        ?array $corrected = null,
        ?DateTimeImmutable $updatedAt = null,
    ): self {
        $state ??= $this->state;

        return new self(
            $this->id,
            $this->origin,
            $state,
            $propertyId ?? $this->propertyId,
            $fields ?? $this->fields,
            $this->numbers,
            $this->placeAddress,
            $document ?? $this->document,
            $state === BillState::Parsed ? null : ($reason ?? $this->reason),
            $parser ?? $this->parser,
            $this->label,
            $this->recurringId,
            $this->recurringMonth,
            $corrected ?? $this->corrected,
            $this->createdAt,
            $updatedAt ?? $this->updatedAt,
            $this->handledOutside,
        );
    }
}
