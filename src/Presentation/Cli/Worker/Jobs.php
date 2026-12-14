<?php

declare(strict_types=1);

namespace App\Presentation\Cli\Worker;

use App\Application\ImportBills\Data\Imported;
use App\Application\ImportBills\Data\ImportRun;
use App\Application\ImportBills\ImportBills;
use App\Application\MakeRecurringBills\Data\Made;
use App\Application\MakeRecurringBills\Data\MakeRound;
use App\Application\MakeRecurringBills\MakeRecurringBills;
use DateTimeImmutable;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;

/**
 * The worker's scheduled jobs, every hour (and once when it starts): the drop folder imported (a
 * file added in Drive by hand, a missed file event), and the recurring bills' months made (a new
 * month's bills from the first, missed months caught up). The last run is the caller's to keep.
 */
final readonly class Jobs
{
    private const int EVERY = 3600;

    public function __construct(
        private Pipelines $pipelines,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @param ?DateTimeImmutable $lastRun when the jobs last ran
     * @return DateTimeImmutable when they last ran, after this call
     */
    public function due(?DateTimeImmutable $lastRun): DateTimeImmutable
    {
        $now = $this->clock->now();
        if ($lastRun !== null && $now->getTimestamp() - $lastRun->getTimestamp() < self::EVERY) {
            return $lastRun;
        }
        $this->log('Drop folder imported', $this->pipelines->run(ImportBills::class, new ImportRun()));
        $this->log('Recurring bills made', $this->pipelines->run(MakeRecurringBills::class, new MakeRound()));

        return $now;
    }

    private function log(string $what, Imported|Made|BrokenPipe $result): void
    {
        match (true) {
            $result instanceof BrokenPipe => $this->logger->error("$what: failed: {message}", [
                'message' => $result->exception->getMessage(),
                'exception' => $result->exception,
            ]),
            $result instanceof Imported => $result->bills === [] && $result->duplicates === [] && $result->failed === []
                ? null
                : $this->logger->info(
                    $what,
                    [
                        'bills' => count($result->bills),
                        'duplicates' => count($result->duplicates),
                        'failed' => $result->failed,
                    ],
                ),
            $result instanceof Made => $result->count === 0 ? null : $this->logger->info(
                $what,
                ['bills' => $result->count],
            ),
        };
    }
}
