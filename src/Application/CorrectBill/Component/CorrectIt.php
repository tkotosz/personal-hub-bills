<?php

declare(strict_types=1);

namespace App\Application\CorrectBill\Component;

use App\Application\CorrectBill\Data\Correction;
use App\Application\Shared\Announce;
use App\Application\Shared\Input;
use App\Application\Views\BillView;
use App\Application\Views\Views;
use App\Domain\Bill;
use App\Domain\BillFields;
use App\Domain\Bills;
use App\Domain\InvalidInput;
use App\Domain\NotAllowed;
use App\Domain\NotFound;
use App\Domain\Statements;
use App\Domain\StatementStatus;
use App\Domain\Transaction;
use Psr\Clock\ClockInterface;

/**
 * The fields given replace the bill's and are marked corrected (a later reading keeps them). A
 * bill not readable before becomes `PARSED` once its fields are complete. A bill in a statement
 * that was sent is refused: what was charged stays as it was (void the statement first).
 */
final readonly class CorrectIt
{
    public function __construct(
        private Bills $bills,
        private Statements $statements,
        private Announce $announce,
        private Transaction $transaction,
        private ClockInterface $clock,
        private Views $views,
    ) {
    }

    public function __invoke(Correction $correction): BillView|NotFound|InvalidInput|NotAllowed
    {
        $bill = $this->bills->get($correction->billId);
        if ($bill === null) {
            return NotFound::bill($correction->billId);
        }
        $statement = $this->statements->holding([$bill->id])[$bill->id] ?? null;
        if ($statement !== null && $statement->status !== StatementStatus::Draft) {
            return new NotAllowed(
                'BILL_IN_SENT_STATEMENT',
                "The bill was charged in the statement of {$statement->month->asString()}, sent already",
            );
        }
        $parsed = self::fields($correction, $bill);
        if ($parsed instanceof InvalidInput) {
            return $parsed;
        }
        [$fields, $names] = $parsed;
        if ($names === []) {
            return new InvalidInput('NOTHING_TO_CORRECT', ['input'], 'Give at least one field to correct.');
        }
        $corrected = $bill->corrected($fields, $names, $this->clock->now());
        $this->transaction->run(function () use ($corrected): void {
            $this->bills->save($corrected);
            $this->announce->bill($corrected, 'corrected');
        });

        return $this->views->bill($corrected);
    }

    /** @return array{BillFields, list<string>}|InvalidInput the fields given, and their names */
    private static function fields(Correction $c, Bill $bill): array|InvalidInput
    {
        $type = $c->type === null ? null : Input::type($c->type, ['input', 'type']);
        $kind = $c->kind === null ? null : Input::kind($c->kind, ['input', 'kind']);
        $issuedOn = $c->issuedOn === null ? null : Input::day($c->issuedOn, ['input', 'issuedOn']);
        $dueOn = $c->dueOn === null ? null : Input::day($c->dueOn, ['input', 'dueOn']);
        $currency = $c->currency === null ? null : Input::currency($c->currency, ['input', 'currency']);
        $period = null;
        if ($c->periodFrom !== null || $c->periodTo !== null) {
            $from = $c->periodFrom ?? $bill->fields->period?->from->asString();
            $to = $c->periodTo ?? $bill->fields->period?->to->asString();
            $period = $from === null || $to === null
                ? new InvalidInput('INVALID_PERIOD', ['input'], 'A usage period needs both its first and its last day.')
                : Input::period($from, $to, ['input']);
        }
        if ($type instanceof InvalidInput) {
            return $type;
        }
        if ($kind instanceof InvalidInput) {
            return $kind;
        }
        if ($issuedOn instanceof InvalidInput) {
            return $issuedOn;
        }
        if ($dueOn instanceof InvalidInput) {
            return $dueOn;
        }
        if ($currency instanceof InvalidInput) {
            return $currency;
        }
        if ($period instanceof InvalidInput) {
            return $period;
        }
        $provider = $c->provider === null ? null : trim($c->provider);
        $number = $c->number === null ? null : trim($c->number);
        $fields = new BillFields(
            provider: $provider === '' ? null : $provider,
            type: $type,
            number: $number === '' ? null : $number,
            issuedOn: $issuedOn,
            period: $period,
            dueOn: $dueOn,
            kind: $kind,
            total: $c->total,
            amountToPay: $c->amountToPay,
            balance: $c->balance,
            currency: $currency ?? 'HUF',
        );
        $given = [
            'provider' => $c->provider, 'type' => $c->type, 'number' => $c->number, 'issuedOn' => $c->issuedOn,
            'period' => $period, 'dueOn' => $c->dueOn, 'kind' => $c->kind, 'total' => $c->total,
            'amountToPay' => $c->amountToPay, 'balance' => $c->balance, 'currency' => $c->currency,
        ];

        return [$fields, array_keys(array_filter($given, static fn (mixed $v): bool => $v !== null))];
    }
}
