<?php

declare(strict_types=1);

namespace App\Presentation\Events;

/**
 * The events the service listens to: its queue on the `events` exchange (named after the service;
 * the platform lets its broker user use only `bills` and `bills.*`) and the routing key patterns
 * bound to it: a file created in, or moved into, files (a file dropped into `bills/import/` is
 * imported at once), and search's reindex requests. `db:migrate` declares them; the worker
 * consumes them.
 */
final readonly class Subscriptions
{
    public const string QUEUE = 'bills';

    /** @var list<string> */
    public const array PATTERNS = ['files.file.created', 'files.file.moved', 'search.reindex.requested'];
}
