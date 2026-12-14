<?php

declare(strict_types=1);

namespace App\Application\Shared;

use App\Domain\Bill;
use App\Domain\Bills;
use App\Domain\BillState;
use App\Domain\Events;
use App\Domain\NotAllowed;
use App\Domain\Notification;
use App\Domain\Properties;
use App\Domain\SearchDocument;
use App\Domain\Statement;
use App\Domain\StatementTotals;
use RuntimeException;

/**
 * What a change announces, with the change (call it inside its transaction): the thin event, the
 * search document, and for a bill that needs the owner, a notification.
 */
final readonly class Announce
{
    public function __construct(private Events $events, private Properties $properties, private Bills $bills)
    {
    }

    /**
     * A bill's change (`bills.bill.<what>`, none when null), then its state's own event when it is
     * unassigned or unreadable (with a notification), and its search document.
     *
     * @throws RuntimeException
     */
    public function bill(Bill $bill, ?string $what): void
    {
        if ($what !== null) {
            $this->events->bill($what, $bill->id);
        }
        if ($bill->state !== BillState::Parsed && $what !== 'corrected') {
            $this->events->bill(strtolower($bill->state->value), $bill->id);
            $notification = Notification::ofBill($bill);
            if ($notification !== null) {
                $this->events->notify($notification);
            }
        }
        $this->document($bill);
    }

    /** @throws RuntimeException */
    public function document(Bill $bill): void
    {
        $property = $bill->propertyId === null ? null : $this->properties->get($bill->propertyId);
        $this->events->document(SearchDocument::ofBill($bill, $property));
    }

    /** @throws RuntimeException */
    public function billDeleted(Bill $bill): void
    {
        $this->events->bill('deleted', $bill->id);
        $this->events->documentDeleted('bill', $bill->id);
    }

    /**
     * A statement's change (`bills.statement.<what>`, none when null) and its search document.
     *
     * @throws RuntimeException
     */
    public function statement(Statement $statement, ?string $what): void
    {
        if ($what !== null) {
            $this->events->statement($what, $statement->id);
        }
        $totals = StatementTotals::of($statement, $this->bills->some($statement->billIds()));
        $this->events->document(SearchDocument::ofStatement(
            $statement,
            $this->properties->get($statement->propertyId),
            $totals instanceof NotAllowed ? null : $totals,
        ));
    }

    /** @throws RuntimeException */
    public function statementDeleted(Statement $statement): void
    {
        $this->events->documentDeleted('statement', $statement->id);
    }
}
