<?php

declare(strict_types=1);

namespace App\Application\MarkHandledOutside\Data;

/** Bills to mark as passed on outside the hub, and why (the note). */
final readonly class HandledOutsideMarking
{
    /** @param list<string> $billIds */
    public function __construct(public array $billIds, public string $note)
    {
    }
}
