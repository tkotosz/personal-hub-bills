<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\NumberKind;
use App\Domain\PersonalIdentifier;
use App\Domain\PersonalIdentifiers;
use DateTimeImmutable;
use RuntimeException;

/** The numbers learned from the owner's own bills, in PostgreSQL (`migrations/003-own-costs.sql`). */
final readonly class PostgresPersonalIdentifiers implements PersonalIdentifiers
{
    public function __construct(private Database $database)
    {
    }

    public function all(): array
    {
        $known = [];
        foreach ($this->database->rows('SELECT value, kind FROM personal_identifiers ORDER BY value') as $row) {
            $kind = NumberKind::tryFrom(Database::string($row, 'kind') ?? '');
            $value = Database::string($row, 'value');
            if ($kind === null || $value === null) {
                throw new RuntimeException('A stored personal identifier is not one');
            }
            $known[] = new PersonalIdentifier($value, $kind);
        }

        return $known;
    }

    public function learn(array $numbers, DateTimeImmutable $at): void
    {
        foreach ($numbers as $number) {
            $this->database->execute(
                'INSERT INTO personal_identifiers (value, kind, learned_at) VALUES (?, ?, ?) ON CONFLICT DO NOTHING',
                [$number->value, $number->kind->value, Database::written($at)],
            );
        }
    }

    public function forget(string $value): bool
    {
        return $this->database->execute('DELETE FROM personal_identifiers WHERE value = ?', [$value]) > 0;
    }
}
