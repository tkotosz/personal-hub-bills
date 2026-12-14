<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ChangeRecurringAmount\ChangeRecurringAmount;
use App\Application\ChangeRecurringAmount\Data\AmountChange;
use App\Application\DefineRecurringBill\Data\NewRecurringBill;
use App\Application\DefineRecurringBill\DefineRecurringBill;
use App\Application\DeleteBill\DeleteBill;
use App\Application\EndRecurringBill\Data\RecurringEnd;
use App\Application\EndRecurringBill\EndRecurringBill;
use App\Application\MakeRecurringBills\Data\Made;
use App\Application\MakeRecurringBills\Data\MakeRound;
use App\Application\MakeRecurringBills\MakeRecurringBills;
use App\Application\Shared\ById;
use App\Application\Shared\RecurringView;
use App\Application\Views\BillView;
use App\Domain\Bill;
use App\Domain\BillOrigin;
use App\Domain\Bills;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use RuntimeException;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** Steps about recurring bills: defining, changing and ending them, and the bills they make. */
final readonly class RecurringBillsContext implements Context
{
    public function __construct(private Pipelines $pipelines, private LastResult $last, private Bills $bills)
    {
    }

    #[Given('/^the owner defined the recurring (\w+) "([^"]+)" of "([^"]+)" of (\d+) from (\S+)$/')]
    #[When('/^the owner defines the recurring (\w+) "([^"]+)" of "([^"]+)" of (\d+) from (\S+)$/')]
    public function defines(string $type, string $label, string $property, string $amount, string $first): void
    {
        $this->last->value = $this->pipelines->run(DefineRecurringBill::class, new NewRecurringBill(
            $this->last->property($property),
            $label,
            $type,
            (int) $amount,
            $first,
            null,
        ));
        Assert::isInstanceOf($this->last->value, RecurringView::class);
        $this->last->recurring[$label] = $this->last->value->recurring->id;
    }

    #[When('/^the owner sets the amount of "([^"]+)" to (\d+) from (\S+)$/')]
    public function setsTheAmount(string $label, string $amount, string $from): void
    {
        $this->last->value = $this->pipelines->run(
            ChangeRecurringAmount::class,
            new AmountChange($this->recurring($label), $from, (int) $amount),
        );
        Assert::isInstanceOf($this->last->value, RecurringView::class);
    }

    #[When('/^the owner ends "([^"]+)" with (\S+)$/')]
    public function ends(string $label, string $last): void
    {
        $this->last->value = $this->pipelines->run(
            EndRecurringBill::class,
            new RecurringEnd($this->recurring($label), $last),
        );
        Assert::isInstanceOf($this->last->value, RecurringView::class);
    }

    #[When('the recurring bills are made')]
    public function theRecurringBillsAreMade(): void
    {
        $this->last->value = $this->pipelines->run(MakeRecurringBills::class, new MakeRound());
        Assert::isInstanceOf($this->last->value, Made::class);
    }

    #[Given('/^the owner deleted the recurring bill of (\S+)$/')]
    public function deletedTheRecurringBillOf(string $month): void
    {
        $deleted = $this->pipelines->run(DeleteBill::class, new ById($this->ofMonth($month)->id));
        Assert::isInstanceOf($deleted, BillView::class);
    }

    #[Then('/^"([^"]+)" has recurring bills for (.+)$/')]
    public function hasRecurringBillsFor(string $property, string $months): void
    {
        $made = array_values(array_map(
            static fn (Bill $b): string => $b->recurringMonth?->asString() ?? '',
            array_filter(
                $this->bills->all(),
                fn (Bill $b): bool => $b->origin === BillOrigin::Recurring
                    && $b->propertyId === $this->last->property($property),
            ),
        ));
        sort($made);
        Assert::same($made, explode(', ', $months));
    }

    #[Then('/^the recurring bill of (\S+) is a (\w+) (\w+) bill of (\d+) used from (\S+) to (\S+)$/')]
    public function theRecurringBillOf(
        string $month,
        string $state,
        string $type,
        string $amount,
        string $from,
        string $to,
    ): void {
        $bill = $this->ofMonth($month);
        Assert::same($bill->state->value, $state);
        Assert::same($bill->fields->type?->value, $type);
        Assert::same($bill->fields->total, (int) $amount);
        Assert::same($bill->fields->amountToPay, (int) $amount);
        Assert::same($bill->fields->period?->from->asString(), $from);
        Assert::same($bill->fields->period->to->asString(), $to);
    }

    #[Then('/^(\d+) bills? (?:was|were) removed$/')]
    public function billsWereRemoved(string $count): void
    {
        Assert::isInstanceOf($this->last->value, RecurringView::class);
        Assert::count($this->last->value->removed, (int) $count);
    }

    /** The bill a recurring bill made for a month. */
    private function ofMonth(string $month): Bill
    {
        foreach ($this->bills->all() as $bill) {
            if ($bill->recurringMonth?->asString() === $month) {
                return $bill;
            }
        }
        throw new RuntimeException("No recurring bill of $month");
    }

    private function recurring(string $label): string
    {
        return $this->last->recurring[$label] ?? '';
    }
}
