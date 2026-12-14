<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\Transaction;
use Throwable;

/** A transaction over the in-memory stores: work that throws leaves nothing of what it changed. */
final readonly class InMemoryTransaction implements Transaction
{
    public function __construct(private InMemoryData $data, private InMemoryEvents $events)
    {
    }

    public function run(callable $work): mixed
    {
        $data = clone $this->data;
        $announced = $this->events->announced;
        try {
            return $work();
        } catch (Throwable $exception) {
            $this->data->properties = $data->properties;
            $this->data->identifiers = $data->identifiers;
            $this->data->bills = $data->bills;
            $this->data->recurring = $data->recurring;
            $this->data->made = $data->made;
            $this->data->statements = $data->statements;
            $this->events->announced = $announced;
            throw $exception;
        }
    }
}
