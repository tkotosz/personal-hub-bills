<?php

declare(strict_types=1);

namespace App\Application\VoidStatement\Component;

use App\Application\Shared\Announce;
use App\Application\Shared\ById;
use App\Application\Views\StatementView;
use App\Application\Views\Views;
use App\Domain\NotAllowed;
use App\Domain\NotFound;
use App\Domain\Statements;
use App\Domain\StatementStatus;
use App\Domain\Transaction;
use Psr\Clock\ClockInterface;

/**
 * A sent (or paid) statement voided, for a mistake found later: it stays recorded, its bills are
 * free again and its month can have a new statement. A draft is deleted instead.
 */
final readonly class VoidIt
{
    public function __construct(
        private Statements $statements,
        private Announce $announce,
        private Transaction $transaction,
        private ClockInterface $clock,
        private Views $views,
    ) {
    }

    public function __invoke(ById $ref): StatementView|NotFound|NotAllowed
    {
        $statement = $this->statements->get($ref->id);
        if ($statement === null) {
            return NotFound::statement($ref->id);
        }
        if ($statement->status === StatementStatus::Draft || $statement->status === StatementStatus::Void) {
            return new NotAllowed(
                'NOT_SENT',
                "The statement is {$statement->status->value}: only a sent or paid one is voided (a draft is deleted)",
            );
        }
        $voided = $statement->voided($this->clock->now());
        $this->transaction->run(function () use ($voided): void {
            $this->statements->save($voided);
            $this->announce->statement($voided, 'voided');
        });

        return $this->views->statement($voided);
    }
}
