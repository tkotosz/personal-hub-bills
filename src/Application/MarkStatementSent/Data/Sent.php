<?php

declare(strict_types=1);

namespace App\Application\MarkStatementSent\Data;

use App\Application\Views\StatementView;

/** The statement sent, and why its documents could not be shared (null: shared, nothing to share, or not asked to). */
final readonly class Sent
{
    public function __construct(public StatementView $statement, public ?string $shareProblem)
    {
    }
}
