<?php

declare(strict_types=1);

namespace App\Application\MarkStatementPaid\Component;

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

/** A sent statement marked paid. */
final readonly class MarkPaid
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
        if ($statement->status !== StatementStatus::Sent) {
            return new NotAllowed('NOT_SENT', "The statement is {$statement->status->value}: only a sent one is paid");
        }
        $paid = $statement->paid($this->clock->now());
        $this->transaction->run(function () use ($paid): void {
            $this->statements->save($paid);
            $this->announce->statement($paid, 'paid');
        });

        return $this->views->statement($paid);
    }
}
