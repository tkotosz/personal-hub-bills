<?php

declare(strict_types=1);

namespace App\Application\MarkStatementSent\Data;

/**
 * A draft marked sent: the total the owner approved, the message as it was sent (null: the
 * draft's), and whether its documents are shared too (else a link is made only when asked for).
 */
final readonly class Sending
{
    public function __construct(
        public string $id,
        public int $approvedTotal,
        public ?string $message,
        public bool $share,
    ) {
    }
}
