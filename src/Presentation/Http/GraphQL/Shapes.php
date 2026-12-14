<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL;

use App\Application\Views\BillView;
use App\Application\Views\IdentifierView;
use App\Application\Views\PropertyView;
use App\Application\Views\StatementView;
use App\Domain\FoundNumber;
use App\Domain\InvalidInput;
use App\Domain\NotAllowed;
use App\Domain\NotFound;
use App\Domain\RecurringAmount;
use App\Domain\RecurringBill;
use App\Domain\StatementBill;
use App\Domain\StatementLine;
use DateTimeImmutable;
use DateTimeZone;

/** The use cases' answers in the shapes of `schema/admin.graphql`. */
final readonly class Shapes
{
    /** @return array<string, mixed> */
    public static function property(PropertyView $view): array
    {
        $property = $view->property;
        $address = $property->address;

        return [
            'id' => $property->id,
            'name' => $property->name->asString(),
            'address' => [
                'postcode' => $address->postcode,
                'city' => $address->city,
                'street' => $address->street,
                'number' => $address->number,
                'floorDoor' => $address->floorDoor,
                'text' => $address->asString(),
            ],
            'archived' => $property->isArchived(),
            'archivedAt' => self::time($property->archivedAt),
            'createdAt' => self::time($property->createdAt),
            'identifiers' => array_map(static fn (IdentifierView $i): array => [
                'value' => $i->value,
                'kind' => $i->kind->value,
                'ambiguous' => $i->ambiguous,
            ], $view->identifiers),
            'recurringBills' => array_map(self::recurring(...), $view->recurring),
        ];
    }

    /** @return array<string, mixed> */
    public static function bill(BillView $view): array
    {
        $bill = $view->bill;
        $fields = $bill->fields;

        return [
            'id' => $bill->id,
            'origin' => $bill->origin->value,
            'state' => $bill->state->value,
            'reason' => $bill->reason,
            'propertyId' => $bill->propertyId,
            'propertyName' => $view->propertyName,
            'provider' => $fields->provider,
            'type' => $fields->type?->value,
            'number' => $fields->number,
            'issuedOn' => $fields->issuedOn?->asString(),
            'periodFrom' => $fields->period?->from->asString(),
            'periodTo' => $fields->period?->to->asString(),
            'dueOn' => $fields->dueOn?->asString(),
            'kind' => $fields->kind?->value,
            'total' => $fields->total,
            'amountToPay' => $fields->amountToPay,
            'balance' => $fields->balance,
            'currency' => $fields->currency,
            'label' => $bill->label,
            'numbers' => array_map(
                static fn (FoundNumber $n): array => ['kind' => $n->kind->value, 'value' => $n->value],
                $bill->numbers,
            ),
            'placeAddress' => $bill->placeAddress,
            'document' => $bill->document === null ? null : [
                'fileId' => $bill->document->fileId,
                'path' => $bill->document->path,
                'name' => $bill->document->name(),
                'sha256' => $bill->document->sha256,
                'mediaType' => $bill->document->mediaType,
            ],
            'parser' => $bill->parser,
            'corrected' => $bill->corrected,
            'recurringBillId' => $bill->recurringId,
            'recurringMonth' => $bill->recurringMonth?->asString(),
            'statement' => $view->statement === null ? null : [
                'id' => $view->statement->id,
                'month' => $view->statement->month->asString(),
                'status' => $view->statement->status->value,
            ],
            'createdAt' => self::time($bill->createdAt),
            'updatedAt' => self::time($bill->updatedAt),
            'handledOutside' => $bill->handledOutside === null ? null : [
                'note' => $bill->handledOutside->note,
                'at' => self::time($bill->handledOutside->at),
            ],
        ];
    }

    /** @return array<string, mixed> */
    public static function recurring(RecurringBill $recurring): array
    {
        return [
            'id' => $recurring->id,
            'propertyId' => $recurring->propertyId,
            'label' => $recurring->label,
            'type' => $recurring->type->value,
            'amounts' => array_map(static fn (RecurringAmount $a): array => [
                'fromMonth' => $a->from->asString(),
                'amount' => $a->amount,
            ], $recurring->amounts),
            'firstMonth' => $recurring->firstMonth->asString(),
            'lastMonth' => $recurring->lastMonth?->asString(),
            'currency' => $recurring->currency,
            'createdAt' => self::time($recurring->createdAt),
        ];
    }

    /** @return array<string, mixed> */
    public static function statement(StatementView $view): array
    {
        $statement = $view->statement;
        $totals = $view->totals;
        $subtotals = [];
        foreach ($totals === null ? [] : $totals->byType as $type => $amount) {
            $subtotals[] = ['type' => $type, 'amount' => $amount];
        }

        return [
            'id' => $statement->id,
            'propertyId' => $statement->propertyId,
            'propertyName' => $view->propertyName,
            'month' => $statement->month->asString(),
            'status' => $statement->status->value,
            'bills' => array_values(array_filter(array_map(
                static function (StatementBill $line) use ($view): ?array {
                    $bill = $view->bills[$line->billId] ?? null;

                    return $bill === null ? null : [
                        'bill' => self::bill(new BillView($bill, $view->propertyName, null)),
                        'charge' => $line->charge->value,
                        'amount' => $bill->amount($line->charge),
                    ];
                },
                $statement->bills,
            ))),
            'lines' => array_map(
                static fn (StatementLine $l): array => ['label' => $l->label, 'amount' => $l->amount],
                $statement->lines,
            ),
            'subtotals' => $subtotals,
            'total' => $totals?->total,
            'currency' => $totals->currency ?? 'HUF',
            'message' => $statement->message,
            'createdAt' => self::time($statement->createdAt),
            'sentAt' => self::time($statement->sentAt),
            'paidAt' => self::time($statement->paidAt),
            'voidedAt' => self::time($statement->voidedAt),
            'share' => $statement->share === null ? null : [
                'url' => $statement->share->url,
                'fileId' => $statement->share->fileId,
                'path' => $statement->share->path,
                'expiresAt' => self::time($statement->share->expiresAt),
            ],
        ];
    }

    /**
     * A connection of nodes from an offset.
     *
     * @param list<array<string, mixed>> $nodes
     * @return array{nodes: list<array<string, mixed>>, pageInfo: array{hasNextPage: bool, endCursor: ?string},
     * totalCount: int}
     */
    public static function page(array $nodes, bool $hasNextPage, int $totalCount, int $offset): array
    {
        return [
            'nodes' => $nodes,
            'pageInfo' => [
                'hasNextPage' => $hasNextPage,
                'endCursor' => $hasNextPage ? Arguments::cursor($offset + count($nodes)) : null,
            ],
            'totalCount' => $totalCount,
        ];
    }

    /** @return list<array{path: list<string>|null, code: string, message: string}> */
    public static function userErrors(InvalidInput|NotFound|NotAllowed $error): array
    {
        return [match (true) {
            $error instanceof InvalidInput => [
                'path' => $error->path,
                'code' => $error->code,
                'message' => $error->message,
            ],
            $error instanceof NotFound => [
                'path' => null,
                'code' => 'NOT_FOUND',
                'message' => "$error->message: $error->id",
            ],
            $error instanceof NotAllowed => ['path' => null, 'code' => $error->code, 'message' => $error->message],
        }];
    }

    public static function time(?DateTimeImmutable $time): ?string
    {
        return $time?->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.v\Z');
    }
}
