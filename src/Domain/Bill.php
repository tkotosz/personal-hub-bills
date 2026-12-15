<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/**
 * One document from a provider, or one bill entered by hand or made by a recurring bill: its
 * property, or kept as the owner's own (`personal`: a phone bill, a premium; no property), or
 * neither while unassigned; what it says, the numbers and the place-of-use address found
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
        public bool $personal = false,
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
            $this->personal,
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
            $this->personal,
        );
    }

    public function assignedTo(string $propertyId, DateTimeImmutable $at): self
    {
        return $this->placed($propertyId, false, $at);
    }

    /** Kept as the owner's own: no property, no statement ever takes it. */
    public function keptPersonal(DateTimeImmutable $at): self
    {
        return $this->placed(null, true, $at);
    }

    /** Whether it has its place: a property, or kept as the owner's own. */
    public function isPlaced(): bool
    {
        return $this->propertyId !== null || $this->personal;
    }

    /** The folder of its document in files: its property's, the owner's own, or `bills/unknown`. */
    public function folder(): string
    {
        return match (true) {
            $this->propertyId !== null => "bills/$this->propertyId",
            $this->personal => BillFiles::PERSONAL,
            default => BillFiles::UNKNOWN,
        };
    }

    /**
     * The numbers that identify the owner's own bills (customer, contract, payer): none for a bill
     * that has a place of use (a place-of-use number or address on it), whose account other bills
     * of that place may share.
     *
     * @return list<FoundNumber>
     */
    public function ownerNumbers(): array
    {
        if ($this->placeNumbers() !== [] || trim($this->placeAddress ?? '') !== '') {
            return [];
        }

        return array_values(
            array_filter($this->numbers, static fn (FoundNumber $n): bool => !$n->kind->identifiesPlace()),
        );
    }

    private function placed(?string $propertyId, bool $personal, DateTimeImmutable $at): self
    {
        return new self(
            $this->id,
            $this->origin,
            $this->state,
            $propertyId,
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
            $this->handledOutside,
            $personal,
        );
    }

    public function withDocument(Document $document, DateTimeImmutable $at): self
    {
        return $this->with(document: $document, updatedAt: $at);
    }

    /**
     * What a parser read (or could not read: null fields and the reason), the fields corrected by
     * hand kept. Placed (a property, or the owner's own), it is `PARSED` when the fields are
     * complete, else `UNREADABLE`; not placed, `UNASSIGNED`.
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

    /** Its state from its place and fields; the reason kept when it is not parsed. */
    private function settled(?string $reason): self
    {
        if (!$this->isPlaced()) {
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
            $this->personal,
        );
    }
}
