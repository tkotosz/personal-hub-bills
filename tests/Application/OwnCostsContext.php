<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\DefineRecurringBill\Data\NewRecurringBill;
use App\Application\DefineRecurringBill\DefineRecurringBill;
use App\Application\ForgetPersonalIdentifier\Data\PersonalIdentifierToForget;
use App\Application\ForgetPersonalIdentifier\ForgetPersonalIdentifier;
use App\Application\ListPersonalIdentifiers\Data\PersonalIdentifiersQuery;
use App\Application\ListPersonalIdentifiers\ListPersonalIdentifiers;
use App\Application\Shared\RecurringView;
use App\Application\ShowCosts\Data\CostsQuery;
use App\Application\ShowCosts\ShowCosts;
use App\Application\ShowRecurringCosts\Data\RecurringCostsQuery;
use App\Application\ShowRecurringCosts\Data\RecurringCostsView;
use App\Application\ShowRecurringCosts\ShowRecurringCosts;
use App\Application\Views\PersonalIdentifierList;
use App\Domain\Bill;
use App\Domain\Bills;
use App\Domain\CostAmount;
use App\Domain\CostGroup;
use App\Domain\Costs;
use App\Domain\PersonalIdentifier;
use App\Domain\RecurringCost;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

use function Safe\preg_match_all;

/**
 * Steps about the owner's own costs: the numbers learned from their own bills, recurring bills
 * of their own and on other schedules, and what the bills and the fixed charges add up to.
 */
final readonly class OwnCostsContext implements Context
{
    private const string RECURRING = '(personal )?(monthly|quarterly|yearly) recurring (\w+) "([^"]+)"'
        . '(?: of "([^"]+)")? of (\d+) from (\S+)$/';

    public function __construct(private Pipelines $pipelines, private LastResult $last, private Bills $bills)
    {
    }

    #[Then('the owner\'s own bills know the number :value')]
    public function knowTheNumber(string $value): void
    {
        Assert::inArray($value, $this->personalNumbers());
    }

    #[Then('the owner\'s own bills do not know the number :value')]
    public function doNotKnowTheNumber(string $value): void
    {
        Assert::notInArray($value, $this->personalNumbers());
    }

    #[When('the owner forgets the personal number :value')]
    public function forgets(string $value): void
    {
        $this->last->value = $this->pipelines->run(
            ForgetPersonalIdentifier::class,
            new PersonalIdentifierToForget($value),
        );
    }

    #[Given('/^the owner defined the ' . self::RECURRING)]
    #[When('/^the owner defines the ' . self::RECURRING)]
    public function defines(
        string $personal,
        string $frequency,
        string $type,
        string $label,
        string $property,
        string $amount,
        string $first,
    ): void {
        $this->last->value = $this->pipelines->run(DefineRecurringBill::class, new NewRecurringBill(
            $personal === '' ? $this->last->property($property) : null,
            $label,
            $type,
            (int) $amount,
            $first,
            null,
            'HUF',
            strtoupper($frequency),
        ));
        if ($this->last->value instanceof RecurringView) {
            $this->last->recurring[$label] = $this->last->value->recurring->id;
        }
    }

    #[Then('/^the recurring "([^"]+)" has bills for (.+)$/')]
    public function hasBillsFor(string $label, string $months): void
    {
        $made = array_map(static fn (Bill $b): string => $b->recurringMonth?->asString() ?? '', $this->made($label));
        sort($made);
        Assert::same($made, explode(', ', $months));
    }

    #[Then('/^its bill of (\S+) is used from (\S+) to (\S+)$/')]
    public function itsBillIsUsed(string $month, string $from, string $to): void
    {
        $bills = array_values(array_filter(
            $this->made(array_key_last($this->last->recurring) ?? ''),
            static fn (Bill $b): bool => $b->recurringMonth?->asString() === $month,
        ));
        Assert::count($bills, 1);
        Assert::same($bills[0]->fields->period?->from->asString(), $from);
        Assert::same($bills[0]->fields->period->to->asString(), $to);
    }

    #[Then('the bills of :label are kept personal')]
    public function theBillsAreKeptPersonal(string $label): void
    {
        $made = $this->made($label);
        Assert::notEmpty($made);
        foreach ($made as $bill) {
            Assert::true($bill->personal);
            Assert::null($bill->propertyId);
        }
    }

    #[When('/^the owner adds up the costs of (\S+) to (\S+) by (\w+)$/')]
    public function addsUp(string $from, string $to, string $groupBy): void
    {
        $this->last->value = $this->pipelines->run(ShowCosts::class, new CostsQuery($from, $to, $groupBy));
    }

    /** A table of a `group` column (the groups' labels) and one column per currency. */
    #[Then('the costs are:')]
    public function theCostsAre(TableNode $table): void
    {
        $costs = $this->costs();
        $expected = [];
        foreach ($table->getColumnsHash() as $row) {
            $label = $row['group'];
            unset($row['group']);
            $expected[$label] = array_filter($row, static fn (string $amount): bool => $amount !== '');
        }
        $actual = [];
        foreach ($costs->groups as $group) {
            $actual[$group->label] = self::amounts($group);
        }
        ksort($actual);
        ksort($expected);
        Assert::same($actual, $expected);
    }

    #[Then('/^the costs come to (.+)$/')]
    public function theCostsComeTo(string $amounts): void
    {
        preg_match_all('/(\d+) ([A-Z]{3})/', $amounts, $found, PREG_SET_ORDER);
        $expected = [];
        foreach ($found as $match) {
            $expected[] = $match[1] . ' ' . $match[2];
        }
        Assert::same(
            array_map(static fn (CostAmount $a): string => "$a->amount $a->currency", $this->costs()->totals),
            $expected,
        );
    }

    #[Then('/^(\d+) bills? (?:is|are) not counted$/')]
    public function notCounted(string $count): void
    {
        Assert::same($this->costs()->notCounted, (int) $count);
    }

    #[Then('/^(\d+) bills? (?:waits|wait) for (?:its|their) place$/')]
    public function waitForTheirPlace(string $count): void
    {
        Assert::same($this->costs()->unassigned, (int) $count);
    }

    #[When('/^the owner looks at the fixed charges of (\S+)$/')]
    public function looksAtTheFixedCharges(string $month): void
    {
        $this->last->value = $this->pipelines->run(ShowRecurringCosts::class, new RecurringCostsQuery($month));
    }

    #[Then('the fixed charges are:')]
    public function theFixedChargesAre(TableNode $table): void
    {
        $view = $this->last->value;
        Assert::isInstanceOf($view, RecurringCostsView::class);
        Assert::same(
            array_map(static fn (RecurringCost $c): array => [
                'label' => $c->recurring->label,
                'amount' => (string) $c->amount,
                'per month' => (string) $c->perMonth,
            ], $view->costs->costs),
            $table->getColumnsHash(),
        );
    }

    #[Then('/^the fixed charges come to (\d+) ([A-Z]{3}) a month$/')]
    public function theFixedChargesComeTo(string $amount, string $currency): void
    {
        $view = $this->last->value;
        Assert::isInstanceOf($view, RecurringCostsView::class);
        Assert::same(
            array_map(static fn (CostAmount $a): string => "$a->amount $a->currency", $view->costs->perMonth),
            ["$amount $currency"],
        );
    }

    /** @return list<string> */
    private function personalNumbers(): array
    {
        $list = $this->pipelines->run(ListPersonalIdentifiers::class, new PersonalIdentifiersQuery());
        Assert::isInstanceOf($list, PersonalIdentifierList::class);

        return array_map(static fn (PersonalIdentifier $p): string => $p->value, $list->identifiers);
    }

    /** @return list<Bill> the bills a recurring bill made */
    private function made(string $label): array
    {
        $id = $this->last->recurring[$label] ?? null;
        Assert::notNull($id, "No recurring bill $label in this scenario");

        return array_values(array_filter($this->bills->all(), static fn (Bill $b): bool => $b->recurringId === $id));
    }

    private function costs(): Costs
    {
        $costs = $this->last->value;
        Assert::isInstanceOf($costs, Costs::class);

        return $costs;
    }

    /** @return array<string, string> a group's totals as currency => amount */
    private static function amounts(CostGroup $group): array
    {
        $amounts = [];
        foreach ($group->totals as $total) {
            $amounts[$total->currency] = (string) $total->amount;
        }

        return $amounts;
    }
}
