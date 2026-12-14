<?php

declare(strict_types=1);

namespace App\Domain;

use Turnout\Pipeline\DomainError;

/** No property, bill, recurring bill or statement with the id given. */
final readonly class NotFound implements DomainError
{
    public function __construct(public string $id, public string $message)
    {
    }

    public static function property(string $id): self
    {
        return new self($id, 'No such property');
    }

    public static function bill(string $id): self
    {
        return new self($id, 'No such bill');
    }

    public static function recurring(string $id): self
    {
        return new self($id, 'No such recurring bill');
    }

    public static function statement(string $id): self
    {
        return new self($id, 'No such statement');
    }
}
