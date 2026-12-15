<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\Bill;
use App\Domain\BillFields;
use App\Domain\BillKind;
use App\Domain\BillOrigin;
use App\Domain\BillState;
use App\Domain\BillType;
use App\Domain\Day;
use App\Domain\Document;
use App\Domain\FoundNumber;
use App\Domain\HandledOutside;
use App\Domain\Month;
use App\Domain\NumberKind;
use App\Domain\Period;
use RuntimeException;
use Safe\Exceptions\JsonException;

use function Safe\json_decode;
use function Safe\json_encode;

/** Bills as rows of the `bills` table, and back: a row that is no valid bill throws. */
final readonly class BillRows
{
    public const string COLUMNS = 'id, origin, state, property_id, provider, type, number, issued_on, period_from, '
        . 'period_to, due_on, kind, total, amount_to_pay, balance, currency, numbers, place_address, document_file_id, '
        . 'document_path, document_sha256, document_media_type, reason, parser, label, recurring_id, recurring_month, '
        . 'corrected, created_at, updated_at, handled_outside_note, handled_outside_at, personal';

    /** The columns as selected: dates as `YYYY-MM-DD`, times as text, JSON as text. */
    public static function select(): string
    {
        $columns = [];
        foreach (explode(', ', self::COLUMNS) as $column) {
            $columns[] = match ($column) {
                'issued_on', 'period_from', 'period_to', 'due_on' => "to_char($column, 'YYYY-MM-DD') AS $column",
                'created_at', 'updated_at', 'handled_outside_at' => Database::timeColumn($column),
                'numbers', 'corrected' => "$column::text AS $column",
                default => $column,
            };
        }

        return implode(', ', $columns);
    }

    /** @return list<mixed> the values of COLUMNS, in order */
    public static function values(Bill $bill): array
    {
        $fields = $bill->fields;

        return [
            $bill->id,
            $bill->origin->value,
            $bill->state->value,
            $bill->propertyId,
            $fields->provider,
            $fields->type?->value,
            $fields->number,
            $fields->issuedOn?->asString(),
            $fields->period?->from->asString(),
            $fields->period?->to->asString(),
            $fields->dueOn?->asString(),
            $fields->kind?->value,
            $fields->total,
            $fields->amountToPay,
            $fields->balance,
            $fields->currency,
            json_encode(array_map(
                static fn (FoundNumber $n): array => ['kind' => $n->kind->value, 'value' => $n->value],
                $bill->numbers,
            )),
            $bill->placeAddress,
            $bill->document?->fileId,
            $bill->document?->path,
            $bill->document?->sha256,
            $bill->document?->mediaType,
            $bill->reason,
            $bill->parser,
            $bill->label,
            $bill->recurringId,
            $bill->recurringMonth?->asString(),
            json_encode($bill->corrected),
            Database::written($bill->createdAt),
            Database::written($bill->updatedAt),
            $bill->handledOutside?->note,
            Database::written($bill->handledOutside?->at),
            $bill->personal ? 'true' : 'false',
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @throws RuntimeException
     */
    public static function bill(array $row): Bill
    {
        $from = self::day($row, 'period_from');
        $to = self::day($row, 'period_to');
        $fileId = Database::string($row, 'document_file_id');
        $path = Database::string($row, 'document_path');
        $sha256 = Database::string($row, 'document_sha256');
        $month = Database::string($row, 'recurring_month');

        return new Bill(
            Database::id($row),
            BillOrigin::tryFrom(
                Database::string($row, 'origin') ?? '',
            ) ?? throw new RuntimeException('A stored bill has no origin'),
            BillState::tryFrom(
                Database::string($row, 'state') ?? '',
            ) ?? throw new RuntimeException('A stored bill has no state'),
            Database::string($row, 'property_id'),
            new BillFields(
                provider: Database::string($row, 'provider'),
                type: BillType::tryFrom(Database::string($row, 'type') ?? ''),
                number: Database::string($row, 'number'),
                issuedOn: self::day($row, 'issued_on'),
                period: $from === null || $to === null ? null : Period::from($from, $to),
                dueOn: self::day($row, 'due_on'),
                kind: BillKind::tryFrom(Database::string($row, 'kind') ?? ''),
                total: Database::int($row, 'total'),
                amountToPay: Database::int($row, 'amount_to_pay'),
                balance: Database::int($row, 'balance'),
                currency: Database::string($row, 'currency') ?? 'HUF',
            ),
            self::numbers(Database::string($row, 'numbers') ?? '[]'),
            Database::string($row, 'place_address'),
            $fileId === null || $fileId === '' || $path === null || $path === '' || $sha256 === null
                ? null
                : new Document($fileId, $path, $sha256, Database::string($row, 'document_media_type')),
            Database::string($row, 'reason'),
            Database::string($row, 'parser'),
            Database::string($row, 'label'),
            Database::string($row, 'recurring_id'),
            $month === null ? null : Month::from($month),
            self::strings(Database::string($row, 'corrected') ?? '[]'),
            Database::time($row['created_at'] ?? null) ?? throw new RuntimeException('A stored bill has no time'),
            Database::time($row['updated_at'] ?? null) ?? throw new RuntimeException('A stored bill has no time'),
            self::handledOutside($row),
            Database::bool($row, 'personal'),
        );
    }

    /** @param array<string, mixed> $row */
    private static function handledOutside(array $row): ?HandledOutside
    {
        $at = Database::time($row['handled_outside_at'] ?? null);
        if ($at === null) {
            return null;
        }
        $handled = HandledOutside::from(Database::string($row, 'handled_outside_note') ?? '', $at);

        return $handled instanceof HandledOutside ? $handled : throw new RuntimeException('A stored bill has no note');
    }

    /** @param array<string, mixed> $row */
    private static function day(array $row, string $column): ?Day
    {
        $text = Database::string($row, $column);

        return $text === null ? null : Day::from($text);
    }

    /** @return list<FoundNumber> */
    private static function numbers(string $json): array
    {
        $numbers = [];
        foreach (self::decoded($json) as $entry) {
            $kind = is_array($entry) && is_string($entry['kind'] ?? null) ? NumberKind::tryFrom($entry['kind']) : null;
            $value = is_array($entry) && is_string($entry['value'] ?? null) ? $entry['value'] : null;
            $number = $kind === null || $value === null ? null : FoundNumber::from($kind, $value);
            $numbers[] = $number ?? throw new RuntimeException('A stored bill has a number that is none');
        }

        return $numbers;
    }

    /** @return list<string> */
    private static function strings(string $json): array
    {
        return array_values(array_filter(self::decoded($json), is_string(...)));
    }

    /** @return list<mixed> */
    private static function decoded(string $json): array
    {
        try {
            $decoded = json_decode($json, true);
        } catch (JsonException $exception) {
            throw new RuntimeException('A stored bill has broken JSON: ' . $exception->getMessage(), 0, $exception);
        }

        return is_array($decoded) ? array_values($decoded) : [];
    }
}
