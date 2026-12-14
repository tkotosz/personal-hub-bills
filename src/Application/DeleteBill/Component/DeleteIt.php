<?php

declare(strict_types=1);

namespace App\Application\DeleteBill\Component;

use App\Application\Shared\Announce;
use App\Application\Shared\ById;
use App\Application\Views\BillView;
use App\Application\Views\Views;
use App\Domain\BillFiles;
use App\Domain\Bills;
use App\Domain\NotAllowed;
use App\Domain\NotFound;
use App\Domain\Statements;
use App\Domain\Transaction;

/**
 * The bill deleted, with its document (files keeps it restorable for 30 days). A bill in an active
 * statement is refused. A recurring bill's month stays made: it is not made again.
 */
final readonly class DeleteIt
{
    public function __construct(
        private Bills $bills,
        private Statements $statements,
        private BillFiles $files,
        private Announce $announce,
        private Transaction $transaction,
        private Views $views,
    ) {
    }

    public function __invoke(ById $ref): BillView|NotFound|NotAllowed
    {
        $bill = $this->bills->get($ref->id);
        if ($bill === null) {
            return NotFound::bill($ref->id);
        }
        $statement = $this->statements->holding([$bill->id])[$bill->id] ?? null;
        if ($statement !== null) {
            return new NotAllowed(
                'BILL_IN_STATEMENT',
                "The bill is in the statement of {$statement->month->asString()}",
            );
        }
        $view = $this->views->bill($bill);
        $this->transaction->run(function () use ($bill): void {
            $this->bills->delete($bill->id);
            $this->announce->billDeleted($bill);
        });
        $file = $bill->document === null ? null : $this->files->find($bill->document->fileId);
        if ($file !== null) {
            $this->files->delete($file);
        }

        return $view;
    }
}
