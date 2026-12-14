<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/**
 * What was charged on to a tenant for one month: its bills (each with the amount charged), its
 * one-off lines, the message as it was sent, and its status with the dates. A draft can change;
 * marking it sent fixes its contents; a sent one can be paid or voided (it stays recorded, its
 * bills are free again).
 */
final readonly class Statement
{
    /**
     * @param non-empty-string $id
     * @param list<StatementBill> $bills
     * @param list<StatementLine> $lines
     */
    public function __construct(
        public string $id,
        public string $propertyId,
        public Month $month,
        public StatementStatus $status,
        public array $bills,
        public array $lines,
        public ?string $message,
        public DateTimeImmutable $createdAt,
        public ?DateTimeImmutable $sentAt,
        public ?DateTimeImmutable $paidAt,
        public ?DateTimeImmutable $voidedAt,
        public ?ShareLink $share,
    ) {
    }

    /** Whether it holds its bills and its month (every status but void). */
    public function isActive(): bool
    {
        return $this->status !== StatementStatus::Void;
    }

    /** @return list<string> */
    public function billIds(): array
    {
        return array_map(static fn (StatementBill $b): string => $b->billId, $this->bills);
    }

    /**
     * @param list<StatementBill> $bills
     * @param list<StatementLine> $lines
     */
    public function changed(array $bills, array $lines, ?string $message): self
    {
        return new self(
            $this->id,
            $this->propertyId,
            $this->month,
            $this->status,
            $bills,
            $lines,
            $message,
            $this->createdAt,
            $this->sentAt,
            $this->paidAt,
            $this->voidedAt,
            $this->share,
        );
    }

    public function sent(?string $message, DateTimeImmutable $at): self
    {
        return $this->to(StatementStatus::Sent, $message ?? $this->message, sentAt: $at);
    }

    public function paid(DateTimeImmutable $at): self
    {
        return $this->to(StatementStatus::Paid, $this->message, paidAt: $at);
    }

    public function voided(DateTimeImmutable $at): self
    {
        return $this->to(StatementStatus::Void, $this->message, voidedAt: $at);
    }

    public function shared(ShareLink $share): self
    {
        return new self(
            $this->id,
            $this->propertyId,
            $this->month,
            $this->status,
            $this->bills,
            $this->lines,
            $this->message,
            $this->createdAt,
            $this->sentAt,
            $this->paidAt,
            $this->voidedAt,
            $share,
        );
    }

    private function to(
        StatementStatus $status,
        ?string $message,
        ?DateTimeImmutable $sentAt = null,
        ?DateTimeImmutable $paidAt = null,
        ?DateTimeImmutable $voidedAt = null,
    ): self {
        return new self(
            $this->id,
            $this->propertyId,
            $this->month,
            $status,
            $this->bills,
            $this->lines,
            $message,
            $this->createdAt,
            $sentAt ?? $this->sentAt,
            $paidAt ?? $this->paidAt,
            $voidedAt ?? $this->voidedAt,
            $this->share,
        );
    }
}
