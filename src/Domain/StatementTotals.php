<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * A statement's arithmetic, done here and nowhere else: each bill's charged amount, the subtotal
 * of each type, the lines, and the total.
 */
final readonly class StatementTotals
{
    /**
     * @param array<string, int> $charged by bill id
     * @param array<string, int> $byType by BillType value, in the order the bills come
     */
    private function __construct(
        public array $charged,
        public array $byType,
        public int $lines,
        public int $total,
        public string $currency,
    ) {
    }

    /**
     * The totals of a statement from its bills, or why they cannot be added up: a bill missing,
     * without the charged amount, or in another currency.
     *
     * @param array<string, Bill> $bills the statement's bills by id
     */
    public static function of(Statement $statement, array $bills): self|NotAllowed
    {
        $charged = [];
        $byType = [];
        $currency = null;
        foreach ($statement->bills as $line) {
            $bill = $bills[$line->billId] ?? null;
            if ($bill === null) {
                return new NotAllowed('BILL_MISSING', "Bill $line->billId is gone");
            }
            $amount = $bill->amount($line->charge);
            if ($amount === null) {
                return new NotAllowed(
                    'NO_AMOUNT',
                    "Bill $bill->id has no " . ($line->charge === Charge::Total ? 'total' : 'amount to pay'),
                );
            }
            $currency ??= $bill->fields->currency;
            if ($bill->fields->currency !== $currency) {
                return new NotAllowed('MIXED_CURRENCIES', 'The bills of a statement are in one currency');
            }
            $charged[$bill->id] = $amount;
            $type = ($bill->fields->type ?? BillType::Other)->value;
            $byType[$type] = ($byType[$type] ?? 0) + $amount;
        }
        $lines = array_sum(array_map(static fn (StatementLine $l): int => $l->amount, $statement->lines));

        return new self($charged, $byType, $lines, array_sum($charged) + $lines, $currency ?? 'HUF');
    }
}
