<?php

declare(strict_types=1);

namespace App\Application\AnswerReindex\Data;

/** search's request to send the search documents again: its id, and the services asked (null: every one). */
final readonly class ReindexAsked
{
    /** @param list<string>|null $services */
    public function __construct(public string $reindexId, public ?array $services)
    {
    }
}
