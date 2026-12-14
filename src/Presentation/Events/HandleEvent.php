<?php

declare(strict_types=1);

namespace App\Presentation\Events;

use App\Application\AnswerReindex\AnswerReindex;
use App\Application\AnswerReindex\Data\ReindexAsked;
use App\Application\ImportBills\Data\ImportRun;
use App\Application\ImportBills\ImportBills;
use App\Domain\BillFiles;
use CloudEvents\V1\CloudEventInterface;
use OpenTelemetry\API\Globals;
use OpenTelemetry\API\Trace\Propagation\TraceContextPropagator;
use OpenTelemetry\API\Trace\SpanKind;
use OpenTelemetry\API\Trace\StatusCode;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;
use Tkotosz\CloudEventsOutbox\Pdo\Deduplication;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;

/**
 * The way in for events: each event the worker takes from the queue handled by the use case for its
 * type, inside a consumer span that continues the trace of the change that recorded it. A file
 * created in or moved into the drop folder imports the folder: that moves files in files, never
 * inside a transaction that could roll back, and running it twice changes nothing, so it is not
 * deduplicated (the service's own moves out of the folder are announced too, and pass by). Any
 * other event is handled once, deduplicated by its id in the work's transaction. A use case's `BrokenPipe` throws, so
 * the
 * message goes back on the queue and is tried again in a later round.
 */
final readonly class HandleEvent
{
    public function __construct(
        private Pipelines $pipelines,
        private Deduplication $once,
        private LoggerInterface $logger,
    ) {
    }

    /** @throws Throwable what the work throws: the event stays on the queue */
    public function __invoke(CloudEventInterface $event): void
    {
        $parent = TraceContextPropagator::getInstance()->extract(array_filter([
            'traceparent' => $event->getExtension('traceparent'),
            'tracestate' => $event->getExtension('tracestate'),
        ], is_string(...)));
        $span = Globals::tracerProvider()->getTracer('bills')
            ->spanBuilder('consume ' . $event->getType())
            ->setSpanKind(SpanKind::KIND_CONSUMER)
            ->setParent($parent)
            ->startSpan();
        $scope = $span->activate();
        try {
            if (str_starts_with($event->getType(), 'files.')) {
                $this->work($event);
                $ran = true;
            } else {
                $ran = $this->once->once(Subscriptions::QUEUE, $event, $this->work(...));
            }
            $this->logger->info($ran ? 'Event handled' : 'Event seen before: skipped', [
                'eventType' => $event->getType(),
                'eventId' => $event->getId(),
            ]);
        } catch (Throwable $exception) {
            $span->recordException($exception);
            $span->setStatus(StatusCode::STATUS_ERROR, $exception->getMessage());
            throw $exception;
        } finally {
            $scope->detach();
            $span->end();
        }
    }

    /** The path of files' event (`{ id, path }`, contract/files.md). */
    private static function path(CloudEventInterface $event): string
    {
        $data = $event->getData();

        return is_array($data) && is_string($data['path'] ?? null) ? $data['path'] : '';
    }

    /** `{ reindexId, services }` (contract/search.md); services null: every service. */
    private static function reindex(CloudEventInterface $event): ReindexAsked
    {
        $data = $event->getData();
        $data = is_array($data) ? $data : [];
        $services = is_array($data['services'] ?? null)
            ? array_values(array_filter($data['services'], is_string(...)))
            : null;

        return new ReindexAsked(
            is_string($data['reindexId'] ?? null) ? $data['reindexId'] : $event->getId(),
            $services,
        );
    }

    /** @throws RuntimeException when the use case's store is down */
    private function work(CloudEventInterface $event): void
    {
        $result = match ($event->getType()) {
            'files.file.created', 'files.file.moved' => str_starts_with(self::path($event), BillFiles::IMPORT . '/')
                ? $this->pipelines->run(ImportBills::class, new ImportRun())
                : null,
            'search.reindex.requested' => $this->pipelines->run(AnswerReindex::class, self::reindex($event)),
            default => null, // bound by mistake: nothing to do
        };
        if ($result instanceof BrokenPipe) {
            throw new RuntimeException(
                "Handling {$event->getType()} broke: {$result->exception->getMessage()}",
                0,
                $result->exception,
            );
        }
    }
}
