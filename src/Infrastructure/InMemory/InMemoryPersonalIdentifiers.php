<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\PersonalIdentifier;
use App\Domain\PersonalIdentifiers;
use DateTimeImmutable;

/** The numbers learned from the owner's own bills, in memory: for the application tests. */
final readonly class InMemoryPersonalIdentifiers implements PersonalIdentifiers
{
    public function __construct(private InMemoryData $data)
    {
    }

    public function all(): array
    {
        $all = $this->data->personalIdentifiers;
        ksort($all, SORT_STRING);

        return array_values($all);
    }

    public function learn(array $numbers, DateTimeImmutable $at): void
    {
        foreach ($numbers as $number) {
            $this->data->personalIdentifiers[$number->value] ??= new PersonalIdentifier($number->value, $number->kind);
        }
    }

    public function forget(string $value): bool
    {
        $known = isset($this->data->personalIdentifiers[$value]);
        unset($this->data->personalIdentifiers[$value]);

        return $known;
    }
}
