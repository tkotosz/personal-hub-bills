<?php

declare(strict_types=1);

namespace App\Domain;

use Turnout\Pipeline\DomainError;

/**
 * A change the thing's state refuses: a bill that is in another statement, a statement already
 * sent, a total that differs from the one approved. `code` for clients, `message` in words.
 */
final readonly class NotAllowed implements DomainError
{
    public function __construct(public string $code, public string $message)
    {
    }
}
