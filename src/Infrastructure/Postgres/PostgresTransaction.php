<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\Transaction;

/** A transaction on the service's database: the stores' writes and the outbox's events together. */
final readonly class PostgresTransaction implements Transaction
{
    public function __construct(private Database $database)
    {
    }

    public function run(callable $work): mixed
    {
        return $this->database->transaction($work);
    }
}
