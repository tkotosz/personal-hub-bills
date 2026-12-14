<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * A notification for the owner, as personal-hub's notifier takes it (`bills.notification.requested`,
 * contract/notifications.md): delivered once per `dedupeKey`.
 */
final readonly class Notification
{
    public function __construct(
        public string $dedupeKey,
        public string $title,
        public ?string $text,
        public string $link,
    ) {
    }

    /** A bill that needs the owner: no property found for it, or its fields not read. */
    public static function ofBill(Bill $bill): ?self
    {
        $name = $bill->document?->name() ?? 'A bill';

        return match ($bill->state) {
            BillState::Unassigned => new self(
                "bill-unassigned:$bill->id",
                'A bill needs its property',
                "$name: " . ($bill->reason ?? 'no property found for it'),
                "/bills/$bill->id",
            ),
            BillState::Unreadable => new self(
                "bill-unreadable:$bill->id",
                'A bill could not be read',
                "$name: " . ($bill->reason ?? 'its fields were not read'),
                "/bills/$bill->id",
            ),
            BillState::Parsed => null,
        };
    }

    /** @return array<string, string> the event's `data` */
    public function data(): array
    {
        return array_filter([
            'dedupeKey' => $this->dedupeKey,
            'title' => mb_substr($this->title, 0, 100),
            'text' => $this->text === null ? null : mb_substr($this->text, 0, 300),
            'link' => $this->link,
            'urgency' => 'low',
        ], static fn (?string $value): bool => $value !== null);
    }
}
