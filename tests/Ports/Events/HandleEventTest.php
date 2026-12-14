<?php

declare(strict_types=1);

namespace App\Tests\Ports\Events;

use App\Application\AnswerReindex\AnswerReindex;
use App\Application\AnswerReindex\Data\ReindexAsked;
use App\Application\AnswerReindex\Data\Reindexed;
use App\Application\ImportBills\Data\Imported;
use App\Application\ImportBills\Data\ImportRun;
use App\Application\ImportBills\ImportBills;
use App\Presentation\Events\HandleEvent;
use App\Tests\TestContainer;
use CloudEvents\V1\CloudEvent;
use PDO;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tkotosz\CloudEventsOutbox\Pdo\Deduplication;
use Tkotosz\Container\Container;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\DomainError;
use Turnout\Pipeline\Pipeline;
use Turnout\Pipelines;
use Turnout\Testing\StandIn;

/**
 * A port test of the way in for events: files' events about the drop folder run the import (every
 * time: it is safe to repeat), files' other events nothing; search's reindex request made into the
 * use case's command, handled once; a use case that broke thrown, so the message stays on the
 * queue.
 */
final class HandleEventTest extends TestCase
{
    public function testAFileInTheDropFolderImportsIt(): void
    {
        $runs = 0;
        $import = Pipeline::for(ImportRun::class)->pipe(static function (ImportRun $run) use (&$runs): Imported {
            ++$runs;

            return new Imported([], []);
        });
        $handle = self::handler([ImportBills::class => $import]);

        $handle(new CloudEvent('e1', 'files', 'files.file.created', ['id' => 'f1', 'path' => 'bills/import/a.pdf']));
        $handle(new CloudEvent('e1', 'files', 'files.file.created', ['id' => 'f1', 'path' => 'bills/import/a.pdf']));
        $handle(new CloudEvent('e2', 'files', 'files.file.moved', [
            'id' => 'f2',
            'path' => 'bills/import/b.pdf',
            'from' => 'inbox/b.pdf',
        ]));
        $handle(new CloudEvent('e3', 'files', 'files.file.moved', [
            'id' => 'f2',
            'path' => 'bills/p1/b.pdf',
            'from' => 'bills/import/b.pdf',
        ]));
        $handle(new CloudEvent('e4', 'files', 'files.file.created', ['id' => 'f3', 'path' => 'inbox/c.pdf']));

        self::assertSame(3, $runs);
    }

    public function testTheReindexRequestIsTheCommandAndARepeatIsSkipped(): void
    {
        $received = [];
        $answer = Pipeline::for(ReindexAsked::class)->pipe(
            static function (ReindexAsked $asked) use (&$received): Reindexed {
                $received[] = $asked;

                return new Reindexed(3);
            },
        );
        $handle = self::handler([AnswerReindex::class => $answer]);
        $event = new CloudEvent(
            'e1',
            'search',
            'search.reindex.requested',
            ['reindexId' => 'r1', 'services' => ['bills']],
        );

        $handle($event);
        $handle($event);
        $handle(new CloudEvent('e2', 'search', 'search.reindex.requested', ['reindexId' => 'r2', 'services' => null]));

        self::assertEquals([new ReindexAsked('r1', ['bills']), new ReindexAsked('r2', null)], $received);
    }

    public function testAUseCaseThatBrokeThrows(): void
    {
        $broke = new BrokenPipe(new RuntimeException('files down'), 'ImportWaiting');
        $handle = self::handler([ImportBills::class => StandIn::giving($broke)]);

        $this->expectException(RuntimeException::class);
        $handle(new CloudEvent('e1', 'files', 'files.file.created', ['id' => 'f1', 'path' => 'bills/import/a.pdf']));
    }

    /** @param array<class-string, Pipeline<mixed, mixed, DomainError>|StandIn> $useCases */
    private static function handler(array $useCases): HandleEvent
    {
        $pdo = new PDO('sqlite::memory:', options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec(
            'CREATE TABLE processed_events (consumer TEXT, event_id TEXT, processed_at TEXT, '
            . 'PRIMARY KEY (consumer, event_id))',
        );

        return TestContainer::create([
            Pipelines::class => static fn (Container $c): Pipelines => new Pipelines($c)->with($useCases),
            Deduplication::class => new Deduplication($pdo),
        ])->get(HandleEvent::class);
    }
}
