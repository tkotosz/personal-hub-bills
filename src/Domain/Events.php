<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;

/**
 * What the service announces on the platform's `events` exchange, recorded with the change that
 * causes it (inside its transaction): thin events about bills and statements, notifications for
 * the notifier, search documents for search.
 */
interface Events
{
    /**
     * `bills.bill.<what>`: imported, assigned, unassigned, unreadable, corrected, deleted.
     *
     * @throws RuntimeException
     */
    public function bill(string $what, string $billId): void;

    /**
     * `bills.statement.<what>`: created, sent, paid, voided.
     *
     * @throws RuntimeException
     */
    public function statement(string $what, string $statementId): void;

    /** @throws RuntimeException */
    public function notify(Notification $notification): void;

    /** @throws RuntimeException */
    public function document(SearchDocument $document): void;

    /** @throws RuntimeException */
    public function documentDeleted(string $type, string $id): void;

    /** @throws RuntimeException */
    public function reindexed(string $reindexId, int $count): void;
}
