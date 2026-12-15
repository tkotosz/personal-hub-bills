<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use RuntimeException;

/**
 * Where the numbers that identify the owner's own bills are kept: the customer, contract and payer
 * numbers learned from bills kept as personal, so later bills with them are kept personal too. It
 * can be down: that throws.
 */
interface PersonalIdentifiers
{
    /**
     * @return list<PersonalIdentifier>
     * @throws RuntimeException
     */
    public function all(): array;

    /**
     * Learns numbers (one known already is kept once).
     *
     * @param list<FoundNumber> $numbers
     * @throws RuntimeException
     */
    public function learn(array $numbers, DateTimeImmutable $at): void;

    /**
     * Forgets a number learned by mistake.
     *
     * @return bool whether it was known
     * @throws RuntimeException
     */
    public function forget(string $value): bool;
}
