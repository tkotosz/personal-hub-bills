<?php

declare(strict_types=1);

namespace App\Application\AnswerReindex\Component;

use App\Application\AnswerReindex\Data\ReindexAsked;
use App\Application\AnswerReindex\Data\Reindexed;
use App\Application\Shared\Announce;
use App\Domain\Bills;
use App\Domain\Events;
use App\Domain\Statements;
use App\Domain\Transaction;

/**
 * Every bill's and every active statement's search document sent again, then
 * `bills.searchReindex.completed`, when the reindex asks for bills (or for every service).
 */
final readonly class ResendDocuments
{
    public function __construct(
        private Bills $bills,
        private Statements $statements,
        private Announce $announce,
        private Events $events,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(ReindexAsked $asked): Reindexed
    {
        if ($asked->services !== null && !in_array('bills', $asked->services, true)) {
            return new Reindexed(null);
        }

        return new Reindexed($this->transaction->run(function () use ($asked): int {
            $count = 0;
            foreach ($this->bills->all() as $bill) {
                $this->announce->document($bill);
                ++$count;
            }
            foreach ($this->statements->all() as $statement) {
                $this->announce->statement($statement, null);
                ++$count;
            }
            $this->events->reindexed($asked->reindexId, $count);

            return $count;
        }));
    }
}
