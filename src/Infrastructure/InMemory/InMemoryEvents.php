<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\Events;
use App\Domain\Notification;
use App\Domain\SearchDocument;

/**
 * The events in memory: for the application tests, which check what was announced (the event
 * types with their subjects, as `bills.bill.imported <id>`), and the notifications and search
 * documents themselves.
 */
final class InMemoryEvents implements Events
{
    /** @var list<string> */
    public array $announced = [];

    /** @var list<Notification> */
    public array $notifications = [];

    /** @var array<string, SearchDocument> the latest document by `type id` */
    public array $documents = [];

    public function bill(string $what, string $billId): void
    {
        $this->announced[] = "bills.bill.$what $billId";
    }

    public function statement(string $what, string $statementId): void
    {
        $this->announced[] = "bills.statement.$what $statementId";
    }

    public function notify(Notification $notification): void
    {
        $this->announced[] = "bills.notification.requested $notification->dedupeKey";
        $this->notifications[] = $notification;
    }

    public function document(SearchDocument $document): void
    {
        $this->announced[] = "bills.searchDocument.updated $document->type $document->id";
        $this->documents["$document->type $document->id"] = $document;
    }

    public function documentDeleted(string $type, string $id): void
    {
        $this->announced[] = "bills.searchDocument.deleted $type $id";
        unset($this->documents["$type $id"]);
    }

    public function reindexed(string $reindexId, int $count): void
    {
        $this->announced[] = "bills.searchReindex.completed $reindexId $count";
    }
}
