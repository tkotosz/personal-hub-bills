<?php

declare(strict_types=1);

use App\Domain\Archives;
use App\Domain\BillFiles;
use App\Domain\Bills;
use App\Domain\Events;
use App\Domain\Ids;
use App\Domain\PdfText;
use App\Domain\PersonalIdentifiers;
use App\Domain\Properties;
use App\Domain\RecurringBills;
use App\Domain\Shares;
use App\Domain\Statements;
use App\Domain\Transaction;
use App\Infrastructure\Events\CorrelationIdExtension;
use App\Infrastructure\Files\FilesHttp;
use App\Infrastructure\Pdf\Pdftotext;
use App\Infrastructure\Postgres\Connection;
use App\Infrastructure\Postgres\OutboxEvents;
use App\Infrastructure\Postgres\PostgresBills;
use App\Infrastructure\Postgres\PostgresPersonalIdentifiers;
use App\Infrastructure\Postgres\PostgresProperties;
use App\Infrastructure\Postgres\PostgresRecurringBills;
use App\Infrastructure\Postgres\PostgresStatements;
use App\Infrastructure\Postgres\PostgresTransaction;
use App\Infrastructure\Shares\GraphQLShares;
use App\Infrastructure\Uuid7Ids;
use App\Infrastructure\ZipArchives;
use App\Presentation\Cli\Cli;
use App\Presentation\Http\Api;
use App\Presentation\Http\Middleware;
use Monolog\Formatter\JsonFormatter;
use Monolog\Handler\StreamHandler;
use Monolog\Level;
use Monolog\Logger;
use Monolog\LogRecord;
use OpenTelemetry\API\Globals;
use PersonalHub\Sdk\Actor\Actor;
use PersonalHub\Sdk\Actor\ActorExtension;
use PersonalHub\Sdk\Correlation\CorrelationId;
use PersonalHub\Sdk\Logging\LogContext;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpClient\HttpClient;
use Tkotosz\CloudEventsOutbox\Amqp\AmqpUrl;
use Tkotosz\CloudEventsOutbox\EventRecorder;
use Tkotosz\CloudEventsOutbox\Pdo\Deduplication;
use Tkotosz\CloudEventsOutbox\Pdo\PdoOutbox;
use Tkotosz\CloudEventsOutbox\SystemClock;
use Tkotosz\CloudEventsOutbox\TraceContext;
use Tkotosz\Container\Container;
use Turnout\Application;
use Turnout\Console\Commands;
use Turnout\Environment;
use Turnout\Http\Middlewares;
use Turnout\OpenTelemetry\Spans;
use Turnout\Pipeline\Observer;
use Turnout\Trace\Keep;
use Turnout\Trace\Traces;

// What autowiring can't handle: every other class is created from its constructor. The settings
// come from environment variables (personal-hub's bin/add-service writes DATABASE_URL and
// MESSAGE_BROKER_URL into .env.docker; compose.yaml passes them on).

// a setting the service cannot run without
$required = static fn (Container $c, string $name): string => $c->get(Environment::class)->variable($name)
    ?? throw new LogicException("$name is not set (personal-hub's bin/add-service writes it; make setup)");

return [
    // the service over HTTP, the middleware every request goes through first, its console commands
    Application::class => Api::class,
    Middlewares::class => Middleware::class,
    Commands::class => Cli::class,

    // its database and the message broker (the broker only for the worker and the migrations)
    PDO::class => static fn (Container $c): PDO => Connection::fromUrl($required($c, 'DATABASE_URL')),
    AMQPChannel::class => static fn (Container $c): AMQPChannel => AmqpUrl::channel(
        $required($c, 'MESSAGE_BROKER_URL'),
    ),

    // properties, bills, recurring bills and statements in PostgreSQL; their events in the outbox,
    // in the same transaction
    Properties::class => PostgresProperties::class,
    PersonalIdentifiers::class => PostgresPersonalIdentifiers::class,
    Bills::class => PostgresBills::class,
    RecurringBills::class => PostgresRecurringBills::class,
    Statements::class => PostgresStatements::class,
    Transaction::class => PostgresTransaction::class,
    Events::class => OutboxEvents::class,
    Ids::class => Uuid7Ids::class,
    ClockInterface::class => SystemClock::class,
    // months of recurring bills are the owner's local ones (BILLS_TIME_ZONE, Europe/Budapest by default)
    DateTimeZone::class => static fn (Container $c): DateTimeZone => new DateTimeZone(
        $c->get(Environment::class)->variable('BILLS_TIME_ZONE') ?? 'Europe/Budapest',
    ),

    // the documents in the platform's files service (the service's own folder, bills/), read by
    // pdftotext; statements' ZIPs shared through the shares service; both with the service's token
    BillFiles::class => static fn (Container $c): BillFiles => new FilesHttp(
        HttpClient::create(),
        rtrim($c->get(Environment::class)->variable('FILES_URL') ?? 'http://files:8080', '/'),
        $required($c, 'SERVICE_TOKEN'),
    ),
    Shares::class => static fn (Container $c): Shares => new GraphQLShares(
        HttpClient::create(),
        $c->get(Environment::class)->variable('SHARES_URL') ?? 'http://shares:8080/graphql/admin',
        $required($c, 'SERVICE_TOKEN'),
    ),
    PdfText::class => Pdftotext::class,
    Archives::class => ZipArchives::class,

    // events: recorded in the outbox table in the change's transaction, with the trace and the
    // request's correlation id; handled once per event (Deduplication)
    EventRecorder::class => static fn (Container $c): EventRecorder => new EventRecorder(
        new PdoOutbox($c->get(PDO::class)),
        'bills',
        [new TraceContext(), $c->get(CorrelationIdExtension::class), $c->get(ActorExtension::class)],
    ),
    // who does what is being done (personal-hub contract/events.md): the request's client, or
    // `system` outside a request
    Actor::class => static fn (): Actor => new Actor(),
    Deduplication::class => static fn (Container $c): Deduplication => new Deduplication($c->get(PDO::class)),

    // log lines: JSON on the error output, with service, level, correlationId and traceId
    // (personal-hub contract); LOG_LEVEL sets the lowest level written (info by default). The
    // kernel logs a step that threw with this logger (Turnout's LogFailures): its run's id
    // (`runId`, the name of the run's file in var/traces) is copied beside traceId, under "extra"
    CorrelationId::class => static fn (): CorrelationId => new CorrelationId(),
    LoggerInterface::class => static fn (Container $c): LoggerInterface => new Logger(
        'bills',
        [new StreamHandler('php://stderr', match ($c->get(Environment::class)->variable('LOG_LEVEL')) {
            'debug' => Level::Debug,
            'notice' => Level::Notice,
            'warning' => Level::Warning,
            'error' => Level::Error,
            default => Level::Info,
        })->setFormatter(new JsonFormatter())],
        [
            new LogContext($c->get(CorrelationId::class), 'bills'),
            static fn (LogRecord $record): LogRecord => is_string($record->context['runId'] ?? null)
                ? $record->with(extra: [...$record->extra, 'runId' => $record->context['runId']])
                : $record,
        ],
    ),

    // the runs where something broke (a step threw), kept to replay (README "Failed runs"):
    // without values (they may hold personal data), at most 200 a pipeline, the oldest removed
    // first, in var/traces (a volume in compose.yaml). The tests keep none (TestContainer).
    Traces::class => static fn (): Traces => new Traces(
        dirname(__DIR__) . '/var/traces',
        Keep::Failures,
        values: false,
        most: 200,
        root: dirname(__DIR__),
    ),

    // a span for every run and each of its stages (tkotosz/turnout-opentelemetry), from the
    // tracer provider OpenTelemetry's autoloading set up (OTEL_* in compose.yaml): a run's span
    // is a child of the span current when it starts (the request's, an event's consumer span)
    Observer::class => static fn (): Observer => new Spans(Globals::tracerProvider()->getTracer('turnout')),
];
