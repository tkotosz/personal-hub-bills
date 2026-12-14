<?php

declare(strict_types=1);

namespace App\Application\Shared;

use App\Domain\Bills;
use App\Domain\BillState;
use App\Domain\Charge;
use App\Domain\InvalidInput;
use App\Domain\NotAllowed;
use App\Domain\NotFound;
use App\Domain\StatementBill;
use App\Domain\StatementLine;
use App\Domain\Statements;
use RuntimeException;

/**
 * A statement's bills and lines checked: each bill exists, is the property's, was not handled
 * outside the hub, is `PARSED`, is listed once, and is in no other active statement (a bill is in
 * at most one); each line has a label. The amounts are the service's to add up (StatementTotals), never the caller's.
 */
final readonly class StatementContent
{
    public function __construct(private Bills $bills, private Statements $statements)
    {
    }

    /**
     * @param list<StatementBillInput> $bills
     * @param list<StatementLineInput> $lines
     * @return array{list<StatementBill>, list<StatementLine>}|NotFound|InvalidInput|NotAllowed
     * @throws RuntimeException
     */
    public function check(
        string $propertyId,
        ?string $statementId,
        array $bills,
        array $lines,
    ): array|NotFound|InvalidInput|NotAllowed {
        $ids = array_map(static fn (StatementBillInput $b): string => $b->billId, $bills);
        if (count(array_unique($ids)) !== count($ids)) {
            return new InvalidInput('DUPLICATE_BILL', ['input', 'bills'], 'A bill is listed once.');
        }
        $found = $this->bills->some($ids);
        $holding = $this->statements->holding($ids);
        $checked = [];
        foreach ($bills as $input) {
            $bill = $found[$input->billId] ?? null;
            if ($bill === null) {
                return NotFound::bill($input->billId);
            }
            if ($bill->propertyId !== $propertyId) {
                return new NotAllowed('OTHER_PROPERTY', "Bill $bill->id is not the statement's property's");
            }
            if ($bill->handledOutside !== null) {
                return new NotAllowed(
                    'HANDLED_OUTSIDE',
                    "Bill $bill->id was passed on outside the hub ({$bill->handledOutside->note})",
                );
            }
            if ($bill->state !== BillState::Parsed) {
                return new NotAllowed('BILL_NOT_PARSED', "Bill $bill->id is {$bill->state->value}: correct it first");
            }
            $other = $holding[$bill->id] ?? null;
            if ($other !== null && $other->id !== $statementId) {
                return new NotAllowed(
                    'BILL_IN_STATEMENT',
                    "Bill $bill->id is in the statement of {$other->month->asString()} already",
                );
            }
            $charge = $input->charge === null ? Charge::AmountToPay : Input::charge(
                $input->charge,
                ['input', 'bills', 'charge'],
            );
            if ($charge instanceof InvalidInput) {
                return $charge;
            }
            $checked[] = new StatementBill($bill->id, $charge);
        }
        $checkedLines = [];
        foreach ($lines as $line) {
            $checkedLine = StatementLine::from($line->label, $line->amount);
            if ($checkedLine instanceof InvalidInput) {
                return $checkedLine;
            }
            $checkedLines[] = $checkedLine;
        }

        return [$checked, $checkedLines];
    }
}
