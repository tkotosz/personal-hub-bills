<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use DateTimeZone;

/**
 * A bill or a statement as personal-hub's search service keeps it (contract/search.md): its type,
 * a title, its words, a link into the admin app, the date that matters, keywords. Its words
 * describe it, so search finds it by meaning too.
 */
final readonly class SearchDocument
{
    /** @param list<string> $keywords */
    private function __construct(
        public string $type,
        public string $id,
        public string $title,
        public string $text,
        public string $link,
        public ?string $date,
        public array $keywords,
    ) {
    }

    /** A bill: provider (or label), type and usage period as its title; its property (or `Personal`), amount and numbers as its words; dated when it was issued. */
    public static function ofBill(Bill $bill, ?Property $property): self
    {
        $fields = $bill->fields;
        $title = implode(' ', array_filter([
            $fields->provider ?? $bill->label ?? $bill->document?->name() ?? 'Bill',
            $fields->type?->words(),
            $fields->period?->asString(),
        ], static fn (?string $part): bool => $part !== null && $part !== ''));
        $amount = $fields->amountToPay ?? $fields->total;
        $text = implode("\n", array_filter([
            $property?->name->asString() ?? ($bill->personal ? 'Personal' : null),
            $bill->label,
            $amount === null ? null : "$amount $fields->currency",
            $fields->number,
            $bill->document?->name(),
            ...array_map(static fn (FoundNumber $n): string => $n->value, $bill->numbers),
        ], static fn (?string $part): bool => $part !== null && $part !== ''));
        $date = $fields->issuedOn ?? $fields->period?->from;

        return new self(
            'bill',
            $bill->id,
            $title,
            $text,
            "/bills/$bill->id",
            $date === null ? self::time($bill->createdAt) : $date->asString() . 'T00:00:00.000Z',
            array_values(array_filter([
                strtolower($bill->state->value),
                $fields->type === null ? null : strtolower($fields->type->value),
                strtolower($bill->origin->value),
                $bill->personal ? 'personal' : null,
            ], is_string(...))),
        );
    }

    /** A statement: its property and month as its title; its status and total as its words. */
    public static function ofStatement(Statement $statement, ?Property $property, ?StatementTotals $totals): self
    {
        $title = ($property?->name->asString() ?? 'Statement') . ' ' . $statement->month->asString();

        return new self(
            'statement',
            $statement->id,
            $title,
            implode("\n", array_filter([
                'statement ' . strtolower($statement->status->value),
                $totals === null ? null : "$totals->total $totals->currency",
            ], is_string(...))),
            "/bills/statements/$statement->id",
            self::time($statement->sentAt ?? $statement->createdAt),
            ['statement', strtolower($statement->status->value)],
        );
    }

    /** @return array<string, mixed> the `bills.searchDocument.updated` event's data */
    public function data(): array
    {
        return array_filter([
            'type' => $this->type,
            'id' => $this->id,
            'title' => mb_substr($this->title, 0, 300),
            'text' => $this->text === '' ? null : mb_substr($this->text, 0, 20000),
            'link' => $this->link,
            'date' => $this->date,
            'keywords' => $this->keywords,
            'described' => true,
        ], static fn (mixed $v): bool => $v !== null);
    }

    private static function time(DateTimeImmutable $time): string
    {
        return $time->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.v\Z');
    }
}
