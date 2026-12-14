<?php

declare(strict_types=1);

namespace App\Application\Shared;

/** A thing named by its id: the input of the use cases that need nothing else. */
final readonly class ById
{
    public function __construct(public string $id)
    {
    }
}
