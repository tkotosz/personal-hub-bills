<?php

declare(strict_types=1);

namespace App\Application\AnswerReindex\Data;

/** How many documents were sent again (null: bills was not asked). */
final readonly class Reindexed
{
    public function __construct(public ?int $count)
    {
    }
}
