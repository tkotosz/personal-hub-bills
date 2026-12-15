<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use DateTimeImmutable;
use DateTimeZone;
use PDO;
use RuntimeException;
use Throwable;

use function Safe\preg_match;

/**
 * The service's PostgreSQL database as the stores use it: statements run with their values, rows
 * as arrays, work in a transaction (its own, or one already open, which it joins), and any
 * failure as a `RuntimeException` naming what it was doing.
 */
final readonly class Database
{
    private const string UUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

    /** how a time is written: UTC, microseconds */
    private const string WRITE = 'Y-m-d H:i:s.uP';

    /** how a time is read back: PostgreSQL's to_char() pattern, and PHP's for it */
    private const string TEXT = "'YYYY-MM-DD\"T\"HH24:MI:SS.US\"Z\"'";
    private const string READ = 'Y-m-d\TH:i:s.u\Z';

    public function __construct(private PDO $pdo)
    {
    }

    /**
     * @param list<mixed> $values
     * @return list<array<string, mixed>>
     * @throws RuntimeException
     */
    public function rows(string $sql, array $values = []): array
    {
        try {
            $statement = $this->pdo->prepare($sql);
            $statement->execute($values);
            $rows = [];
            foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $named = [];
                foreach (is_array($row) ? $row : [] as $key => $value) {
                    $named[(string) $key] = $value;
                }
                $rows[] = $named;
            }

            return $rows;
        } catch (Throwable $exception) {
            throw new RuntimeException('The database could not be read: ' . $exception->getMessage(), 0, $exception);
        }
    }

    /**
     * @param list<mixed> $values
     * @return int the rows changed
     * @throws RuntimeException
     */
    public function execute(string $sql, array $values = []): int
    {
        try {
            $statement = $this->pdo->prepare($sql);
            $statement->execute($values);

            return $statement->rowCount();
        } catch (Throwable $exception) {
            throw new RuntimeException('The database could not be changed: ' . $exception->getMessage(), 0, $exception);
        }
    }

    /**
     * @template T
     * @param callable(): T $work
     * @return T
     * @throws RuntimeException
     */
    public function transaction(callable $work): mixed
    {
        if ($this->pdo->inTransaction()) {
            return $work();
        }
        $began = false;
        try {
            $this->pdo->beginTransaction();
            $began = true;
            $result = $work();
            $this->pdo->commit();

            return $result;
        } catch (Throwable $exception) {
            if ($began) {
                $this->pdo->rollBack();
            }
            throw $exception instanceof RuntimeException
                ? $exception
                : new RuntimeException('The database could not be changed: ' . $exception->getMessage(), 0, $exception);
        }
    }

    /** Whether a text is a UUID: one that is not names no row (and would fail a uuid comparison). */
    public static function isUuid(string $id): bool
    {
        return preg_match(self::UUID, $id) === 1;
    }

    /** A time column read as text, for time(). */
    public static function timeColumn(string $column): string
    {
        return "to_char($column AT TIME ZONE 'UTC', " . self::TEXT . ") AS $column";
    }

    public static function written(?DateTimeImmutable $time): ?string
    {
        return $time?->format(self::WRITE);
    }

    public static function time(mixed $value): ?DateTimeImmutable
    {
        if (!is_string($value)) {
            return null;
        }
        $time = DateTimeImmutable::createFromFormat(self::READ, $value, new DateTimeZone('UTC'));

        return $time === false ? null : $time;
    }

    /** @param array<string, mixed> $row */
    public static function string(array $row, string $column): ?string
    {
        return is_string($row[$column] ?? null) ? $row[$column] : null;
    }

    /** @param array<string, mixed> $row */
    public static function bool(array $row, string $column): bool
    {
        $value = $row[$column] ?? null;

        return $value === true || $value === 't' || $value === 'true' || $value === 1 || $value === '1';
    }

    /** @param array<string, mixed> $row */
    public static function int(array $row, string $column): ?int
    {
        $value = $row[$column] ?? null;

        return is_int($value) ? $value : (is_string($value) && is_numeric($value) ? (int) $value : null);
    }

    /**
     * @param array<string, mixed> $row
     * @return non-empty-string
     * @throws RuntimeException
     */
    public static function id(array $row, string $column = 'id'): string
    {
        $id = self::string($row, $column);

        return $id === null || $id === '' ? throw new RuntimeException("A stored row has no $column") : $id;
    }
}
