<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/**
 * A property of the owner's: its name, its address, and whether it is archived (an archived
 * property keeps its bills and statements and gets no new bills by matching).
 */
final readonly class Property
{
    /** @param non-empty-string $id */
    public function __construct(
        public string $id,
        public PropertyName $name,
        public Address $address,
        public DateTimeImmutable $createdAt,
        public ?DateTimeImmutable $archivedAt,
    ) {
    }

    public function isArchived(): bool
    {
        return $this->archivedAt !== null;
    }

    public function changed(PropertyName $name, Address $address): self
    {
        return new self($this->id, $name, $address, $this->createdAt, $this->archivedAt);
    }

    public function archived(DateTimeImmutable $at): self
    {
        return new self($this->id, $this->name, $this->address, $this->createdAt, $this->archivedAt ?? $at);
    }
}
