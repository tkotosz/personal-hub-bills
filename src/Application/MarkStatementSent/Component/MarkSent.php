<?php

declare(strict_types=1);

namespace App\Application\MarkStatementSent\Component;

use App\Application\MarkStatementSent\Data\Sending;
use App\Application\MarkStatementSent\Data\Sent;
use App\Application\Shared\Announce;
use App\Application\Shared\ShareDocuments;
use App\Application\Views\Views;
use App\Domain\Bills;
use App\Domain\NotAllowed;
use App\Domain\NotFound;
use App\Domain\Statements;
use App\Domain\StatementStatus;
use App\Domain\StatementTotals;
use App\Domain\Transaction;
use Psr\Clock\ClockInterface;
use RuntimeException;

/**
 * A draft marked sent, which fixes its contents, when the total the owner approved is the one the
 * service computes (else something changed in between: refused, with the computed total). Then
 * its documents are shared (a ZIP and a link), unless it is marked sent without sharing; files or
 * shares being down leaves it sent without a link, with the reason: sharing it again makes the link.
 */
final readonly class MarkSent
{
    public function __construct(
        private Statements $statements,
        private Bills $bills,
        private ShareDocuments $share,
        private Announce $announce,
        private Transaction $transaction,
        private ClockInterface $clock,
        private Views $views,
    ) {
    }

    public function __invoke(Sending $sending): Sent|NotFound|NotAllowed
    {
        $statement = $this->statements->get($sending->id);
        if ($statement === null) {
            return NotFound::statement($sending->id);
        }
        if ($statement->status !== StatementStatus::Draft) {
            return new NotAllowed('NOT_DRAFT', "The statement is {$statement->status->value} already");
        }
        $totals = StatementTotals::of($statement, $this->bills->some($statement->billIds()));
        if ($totals instanceof NotAllowed) {
            return $totals;
        }
        if ($totals->total !== $sending->approvedTotal) {
            return new NotAllowed(
                'TOTAL_CHANGED',
                "The total is $totals->total $totals->currency, not the $sending->approvedTotal approved: "
                . 'check it again',
            );
        }
        $message = $sending->message === null || trim($sending->message) === '' ? null : $sending->message;
        $sent = $statement->sent($message, $this->clock->now());
        $this->transaction->run(function () use ($sent): void {
            $this->statements->save($sent);
            $this->announce->statement($sent, 'sent');
        });
        if (!$sending->share) {
            return new Sent($this->views->statement($sent), null);
        }
        try {
            $shared = $this->share->share($sent);
            $problem = null;
            $sent = $shared instanceof NotAllowed ? $sent : $shared;
        } catch (RuntimeException $exception) {
            $problem = 'The documents could not be shared: ' . $exception->getMessage();
        }

        return new Sent($this->views->statement($sent), $problem);
    }
}
