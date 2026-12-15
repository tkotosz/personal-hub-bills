<?php

declare(strict_types=1);

namespace App\Tests;

use App\Domain\BillFiles;
use App\Domain\Bills;
use App\Domain\Events;
use App\Domain\PdfText;
use App\Domain\PersonalIdentifiers;
use App\Domain\Properties;
use App\Domain\RecurringBills;
use App\Domain\Shares;
use App\Domain\Statements;
use App\Domain\Transaction;
use App\Infrastructure\InMemory\InMemoryBills;
use App\Infrastructure\InMemory\InMemoryData;
use App\Infrastructure\InMemory\InMemoryEvents;
use App\Infrastructure\InMemory\InMemoryFiles;
use App\Infrastructure\InMemory\InMemoryPersonalIdentifiers;
use App\Infrastructure\InMemory\InMemoryProperties;
use App\Infrastructure\InMemory\InMemoryRecurringBills;
use App\Infrastructure\InMemory\InMemoryShares;
use App\Infrastructure\InMemory\InMemoryStatements;
use App\Infrastructure\InMemory\InMemoryTransaction;
use App\Infrastructure\InMemory\TextAsPdf;
use App\Tests\Support\TestClock;
use DateTimeZone;
use PDO;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Tkotosz\Container\Container;
use Turnout\Kernel;
use Turnout\Trace\Traces;

/**
 * The application's own container (config/services.php, as the kernel boots it) with the in-memory
 * stores, events, files and shares in place of PostgreSQL and the platform's services, pdftotext
 * standing in for itself with the made-up bills' text, a clock the tests set, the owner's time
 * zone, and an SQLite database in memory with the service's tables for what
 * reads the database directly (health, metrics): what the application tests (Behat calls
 * `create()` for each scenario, behat.php), the port tests and the end-to-end tests run on. No
 * broker: nothing here sends or takes events.
 */
final class TestContainer
{
    private function __construct()
    {
    }

    /** @param array<string, string|object|null> $services more to put in place (a port test's stand-ins) */
    public static function create(array $services = []): Container
    {
        return self::kernel($services)->container();
    }

    /** @param array<string, string|object|null> $services */
    public static function kernel(array $services = []): Kernel
    {
        $data = new InMemoryData();
        $events = new InMemoryEvents();
        $files = new InMemoryFiles();
        $shares = new InMemoryShares();
        $clock = new TestClock();

        return Kernel::boot(dirname(__DIR__), [
            InMemoryData::class => $data,
            Properties::class => new InMemoryProperties($data),
            PersonalIdentifiers::class => new InMemoryPersonalIdentifiers($data),
            Bills::class => new InMemoryBills($data),
            RecurringBills::class => new InMemoryRecurringBills($data),
            Statements::class => new InMemoryStatements($data),
            Transaction::class => new InMemoryTransaction($data, $events),
            InMemoryEvents::class => $events,
            Events::class => $events,
            InMemoryFiles::class => $files,
            BillFiles::class => $files,
            InMemoryShares::class => $shares,
            Shares::class => $shares,
            PdfText::class => new TextAsPdf(),
            TestClock::class => $clock,
            ClockInterface::class => $clock,
            DateTimeZone::class => new DateTimeZone('Europe/Budapest'),
            PDO::class => self::database(),
            // what the service logs, kept out of the tests' output
            LoggerInterface::class => new NullLogger(),
            // no runs kept: a test's failures are its own output
            Traces::class => null,
            ...$services,
        ]);
    }

    /** SQLite in memory with the tables the health and metrics endpoints read. */
    public static function database(): PDO
    {
        $pdo = new PDO('sqlite::memory:', options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('CREATE TABLE bills (id TEXT PRIMARY KEY, state TEXT)');
        $pdo->exec('CREATE TABLE statements (id TEXT PRIMARY KEY, status TEXT)');
        $pdo->exec('CREATE TABLE outbox (id TEXT PRIMARY KEY)');

        return $pdo;
    }
}
