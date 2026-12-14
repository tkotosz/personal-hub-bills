<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\Address;
use App\Domain\InvalidInput;
use App\Domain\KnownIdentifier;
use App\Domain\NumberKind;
use App\Domain\Properties;
use App\Domain\Property;
use App\Domain\PropertyName;
use DateTimeImmutable;
use RuntimeException;

/** The properties and their learned identifiers in PostgreSQL (`migrations/001-bills.sql`). */
final readonly class PostgresProperties implements Properties
{
    private const string COLUMNS = 'id, name, postcode, city, street, number, floor_door, ';

    public function __construct(private Database $database)
    {
    }

    public function get(string $id): ?Property
    {
        if (!Database::isUuid($id)) {
            return null;
        }
        $rows = $this->database->rows('SELECT ' . self::select() . ' FROM properties WHERE id = ?', [$id]);

        return $rows === [] ? null : self::property($rows[0]);
    }

    public function all(): array
    {
        return array_map(
            self::property(...),
            $this->database->rows('SELECT ' . self::select() . ' FROM properties ORDER BY name COLLATE "C", id'),
        );
    }

    public function save(Property $property): void
    {
        $address = $property->address;
        $this->database->execute(
            'INSERT INTO properties (id, name, postcode, city, street, number, floor_door, created_at, archived_at) '
            . 'VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?) ON CONFLICT (id) DO UPDATE SET name = EXCLUDED.name, '
            . 'postcode = EXCLUDED.postcode, city = EXCLUDED.city, street = EXCLUDED.street, '
            . 'number = EXCLUDED.number, floor_door = EXCLUDED.floor_door, archived_at = EXCLUDED.archived_at',
            [
                $property->id,
                $property->name->asString(),
                $address->postcode,
                $address->city,
                $address->street,
                $address->number,
                $address->floorDoor,
                Database::written($property->createdAt),
                Database::written($property->archivedAt),
            ],
        );
    }

    public function identifiers(): array
    {
        $known = [];
        $rows = $this->database->rows(
            'SELECT value, kind, property_id FROM property_identifiers ORDER BY learned_at, value',
        );
        foreach ($rows as $row) {
            $kind = NumberKind::tryFrom(Database::string($row, 'kind') ?? '');
            $value = Database::string($row, 'value');
            if ($kind === null || $value === null) {
                throw new RuntimeException('A stored identifier is not one');
            }
            $known[] = new KnownIdentifier($value, $kind, Database::id($row, 'property_id'));
        }

        return $known;
    }

    public function learn(string $propertyId, array $numbers, DateTimeImmutable $at): void
    {
        foreach ($numbers as $number) {
            $this->database->execute(
                'INSERT INTO property_identifiers (value, property_id, kind, learned_at) VALUES (?, ?, ?, ?) '
                . 'ON CONFLICT DO NOTHING',
                [$number->value, $propertyId, $number->kind->value, Database::written($at)],
            );
        }
    }

    public function forget(string $propertyId, string $value): bool
    {
        return Database::isUuid($propertyId) && $this->database->execute(
            'DELETE FROM property_identifiers WHERE property_id = ? AND value = ?',
            [$propertyId, $value],
        ) > 0;
    }

    private static function select(): string
    {
        return self::COLUMNS . Database::timeColumn('created_at') . ', ' . Database::timeColumn('archived_at');
    }

    /** @param array<string, mixed> $row */
    private static function property(array $row): Property
    {
        $name = PropertyName::from(Database::string($row, 'name') ?? '');
        $address = Address::from(
            Database::string($row, 'postcode') ?? '',
            Database::string($row, 'city') ?? '',
            Database::string($row, 'street') ?? '',
            Database::string($row, 'number') ?? '',
            Database::string($row, 'floor_door'),
        );
        if ($name instanceof InvalidInput || $address instanceof InvalidInput) {
            throw new RuntimeException('A stored property is not valid');
        }

        return new Property(
            Database::id($row),
            $name,
            $address,
            Database::time($row['created_at'] ?? null) ?? throw new RuntimeException('A stored property has no time'),
            Database::time($row['archived_at'] ?? null),
        );
    }
}
