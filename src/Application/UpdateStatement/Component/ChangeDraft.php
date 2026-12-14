<?php

declare(strict_types=1);

namespace App\Application\UpdateStatement\Component;

use App\Application\Shared\Announce;
use App\Application\Shared\StatementBillInput;
use App\Application\Shared\StatementContent;
use App\Application\Shared\StatementLineInput;
use App\Application\UpdateStatement\Data\StatementChange;
use App\Application\Views\StatementView;
use App\Application\Views\Views;
use App\Domain\Bills;
use App\Domain\InvalidInput;
use App\Domain\NotAllowed;
use App\Domain\NotFound;
use App\Domain\StatementBill;
use App\Domain\StatementLine;
use App\Domain\Statements;
use App\Domain\StatementStatus;
use App\Domain\StatementTotals;
use App\Domain\Transaction;

/** A draft's bills, lines or message changed, checked as a new statement's are. Only a draft changes. */
final readonly class ChangeDraft
{
    public function __construct(
        private Statements $statements,
        private Bills $bills,
        private StatementContent $content,
        private Announce $announce,
        private Transaction $transaction,
        private Views $views,
    ) {
    }

    public function __invoke(StatementChange $change): StatementView|NotFound|InvalidInput|NotAllowed
    {
        $statement = $this->statements->get($change->id);
        if ($statement === null) {
            return NotFound::statement($change->id);
        }
        if ($statement->status !== StatementStatus::Draft) {
            return new NotAllowed('NOT_DRAFT', "The statement is {$statement->status->value}: only a draft changes");
        }
        $bills = $change->bills ?? array_map(
            static fn (StatementBill $b): StatementBillInput => new StatementBillInput($b->billId, $b->charge->value),
            $statement->bills,
        );
        $lines = $change->lines ?? array_map(
            static fn (StatementLine $l): StatementLineInput => new StatementLineInput($l->label, $l->amount),
            $statement->lines,
        );
        $content = $this->content->check($statement->propertyId, $statement->id, $bills, $lines);
        if (!is_array($content)) {
            return $content;
        }
        $message = $change->message === null
            ? $statement->message
            : (trim($change->message) === '' ? null : $change->message);
        $changed = $statement->changed($content[0], $content[1], $message);
        $totals = StatementTotals::of($changed, $this->bills->some($changed->billIds()));
        if ($totals instanceof NotAllowed) {
            return $totals;
        }
        $this->transaction->run(function () use ($changed): void {
            $this->statements->save($changed);
            $this->announce->statement($changed, null);
        });

        return $this->views->statement($changed);
    }
}
