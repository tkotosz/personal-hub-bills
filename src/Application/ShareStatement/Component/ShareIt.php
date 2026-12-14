<?php

declare(strict_types=1);

namespace App\Application\ShareStatement\Component;

use App\Application\Shared\ById;
use App\Application\Shared\ShareDocuments;
use App\Application\Views\StatementView;
use App\Application\Views\Views;
use App\Domain\NotAllowed;
use App\Domain\NotFound;
use App\Domain\Statements;
use App\Domain\StatementStatus;

/** The statement's documents shared again (a new ZIP and a new link), a draft's too. A void one is not shared. */
final readonly class ShareIt
{
    public function __construct(private Statements $statements, private ShareDocuments $share, private Views $views)
    {
    }

    public function __invoke(ById $ref): StatementView|NotFound|NotAllowed
    {
        $statement = $this->statements->get($ref->id);
        if ($statement === null) {
            return NotFound::statement($ref->id);
        }
        if ($statement->status === StatementStatus::Void) {
            return new NotAllowed('VOID', 'The statement is void');
        }
        $shared = $this->share->share($statement);

        return $shared instanceof NotAllowed ? $shared : $this->views->statement($shared);
    }
}
