<?php

declare(strict_types=1);

namespace App\Application\DeleteStatement\Component;

use App\Application\Shared\Announce;
use App\Application\Shared\ById;
use App\Application\Views\StatementView;
use App\Application\Views\Views;
use App\Domain\NotAllowed;
use App\Domain\NotFound;
use App\Domain\Statements;
use App\Domain\StatementStatus;
use App\Domain\Transaction;

/** A draft deleted (its bills are free again). A sent statement is voided instead: it stays recorded. */
final readonly class DeleteDraft
{
    public function __construct(
        private Statements $statements,
        private Announce $announce,
        private Transaction $transaction,
        private Views $views,
    ) {
    }

    public function __invoke(ById $ref): StatementView|NotFound|NotAllowed
    {
        $statement = $this->statements->get($ref->id);
        if ($statement === null) {
            return NotFound::statement($ref->id);
        }
        if ($statement->status !== StatementStatus::Draft) {
            return new NotAllowed('NOT_DRAFT', "The statement is {$statement->status->value}: void it instead");
        }
        $view = $this->views->statement($statement);
        $this->transaction->run(function () use ($statement): void {
            $this->statements->delete($statement->id);
            $this->announce->statementDeleted($statement);
        });

        return $view;
    }
}
