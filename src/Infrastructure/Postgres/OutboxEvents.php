<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\Events;
use App\Domain\Notification;
use App\Domain\SearchDocument;
use RuntimeException;
use Throwable;
use Tkotosz\CloudEventsOutbox\EventRecorder;

/**
 * The service's events, recorded in the outbox table (tkotosz/cloudevents-outbox) on the same
 * connection as the stores, so in the change's transaction; the worker sends them.
 */
final readonly class OutboxEvents implements Events
{
    public function __construct(private EventRecorder $events, private Database $database)
    {
    }

    public function bill(string $what, string $billId): void
    {
        $this->record("bills.bill.$what", $billId, ['id' => $billId]);
    }

    public function statement(string $what, string $statementId): void
    {
        $this->record("bills.statement.$what", $statementId, ['id' => $statementId]);
    }

    public function notify(Notification $notification): void
    {
        $this->record('bills.notification.requested', $notification->dedupeKey, $notification->data());
    }

    public function document(SearchDocument $document): void
    {
        $this->record('bills.searchDocument.updated', $document->id, $document->data());
    }

    public function documentDeleted(string $type, string $id): void
    {
        $this->record('bills.searchDocument.deleted', $id, ['type' => $type, 'id' => $id]);
    }

    public function reindexed(string $reindexId, int $count): void
    {
        $this->record('bills.searchReindex.completed', $reindexId, ['reindexId' => $reindexId, 'count' => $count]);
    }

    /** @param array<string, mixed> $data */
    private function record(string $type, string $subject, array $data): void
    {
        $this->database->transaction(function () use ($type, $subject, $data): void {
            try {
                $this->events->record($type, $subject, $data);
            } catch (Throwable $exception) {
                throw new RuntimeException("$type could not be recorded: " . $exception->getMessage(), 0, $exception);
            }
        });
    }
}
