<?php

declare(strict_types=1);

namespace App\Application\MarkStatementSent\Data;

/** A draft marked sent: the total the owner approved, and the message as it was sent (null: the draft's). */
final readonly class Sending
{
    public function __construct(public string $id, public int $approvedTotal, public ?string $message)
    {
    }
}
