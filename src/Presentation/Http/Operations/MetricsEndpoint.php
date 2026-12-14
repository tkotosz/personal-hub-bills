<?php

declare(strict_types=1);

namespace App\Presentation\Http\Operations;

use PDO;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\Respond;
use Turnout\Http\Routing\Matched;
use Turnout\Http\Routing\Route;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipeline\Pipeline;

/**
 * GET /metrics (personal-hub contract): Prometheus text, metric names `bills_…`, read from the
 * database at each scrape: the events waiting in the outbox (an outbox that does not drain means
 * the worker or the broker is down; the platform's alert reads it), the bills by state (unassigned and
 * unreadable ones need the owner), and the statements by status.
 */
final readonly class MetricsEndpoint
{
    public function __construct(private PDO $pdo, private Respond $respond)
    {
    }

    /** @return Pipeline<ServerRequestInterface, ResponseInterface, NotAccepted|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ServerRequestInterface::class, 'Metrics endpoint')
            ->pipe(Route::get('/metrics'))
            ->pipe(fn (Matched $matched): ResponseInterface => $this->respond
                ->text(200, $this->text())
                ->withHeader('content-type', 'text/plain; version=0.0.4; charset=utf-8'));
    }

    private function text(): string
    {
        return implode("\n", [
            '# HELP bills_outbox_pending Events recorded and not yet sent to the broker.',
            '# TYPE bills_outbox_pending gauge',
            'bills_outbox_pending ' . $this->count('outbox'),
            '# HELP bills_bills Bills kept, by state.',
            '# TYPE bills_bills gauge',
            ...$this->byLabel('bills', 'state', ['UNASSIGNED', 'UNREADABLE', 'PARSED']),
            '# HELP bills_statements Statements, by status.',
            '# TYPE bills_statements gauge',
            ...$this->byLabel('statements', 'status', ['DRAFT', 'SENT', 'PAID', 'VOID']),
        ]) . "\n";
    }

    /** @param 'outbox' $table */
    private function count(string $table): int
    {
        $count = $this->pdo->query("SELECT COUNT(*) FROM $table");

        return $count === false ? 0 : (int) $count->fetchColumn();
    }

    /**
     * A table's rows counted by a column, one line per value (0 for a value with none).
     *
     * @param 'bills'|'statements' $table
     * @param 'state'|'status' $column
     * @param list<string> $values
     * @return list<string>
     */
    private function byLabel(string $table, string $column, array $values): array
    {
        $counts = array_fill_keys($values, 0);
        $rows = $this->pdo->query("SELECT $column, COUNT(*) FROM $table GROUP BY $column");
        foreach ($rows === false ? [] : $rows->fetchAll(PDO::FETCH_NUM) as $row) {
            if (is_array($row) && is_string($row[0] ?? null) && isset($counts[$row[0]])) {
                $counts[$row[0]] = is_numeric($row[1] ?? null) ? (int) $row[1] : 0;
            }
        }
        $lines = [];
        foreach ($counts as $value => $count) {
            $lines[] = "bills_{$table}{" . $column . "=\"$value\"} $count";
        }

        return $lines;
    }
}
