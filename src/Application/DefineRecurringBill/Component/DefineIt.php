<?php

declare(strict_types=1);

namespace App\Application\DefineRecurringBill\Component;

use App\Application\DefineRecurringBill\Data\NewRecurringBill;
use App\Application\Shared\Input;
use App\Application\Shared\MakeMonths;
use App\Application\Shared\RecurringView;
use App\Application\Views\Views;
use App\Domain\BillType;
use App\Domain\Frequency;
use App\Domain\Ids;
use App\Domain\InvalidInput;
use App\Domain\Month;
use App\Domain\NotFound;
use App\Domain\Properties;
use App\Domain\RecurringAmount;
use App\Domain\RecurringBill;
use App\Domain\RecurringBills;
use Psr\Clock\ClockInterface;

/** The recurring bill checked and kept (no property: the owner's own); the bills of its months up to now made at once. */
final readonly class DefineIt
{
    public function __construct(
        private Properties $properties,
        private RecurringBills $recurring,
        private MakeMonths $months,
        private Ids $ids,
        private ClockInterface $clock,
        private Views $views,
    ) {
    }

    public function __invoke(NewRecurringBill $new): RecurringView|NotFound|InvalidInput
    {
        $property = null;
        if ($new->propertyId !== null) {
            $property = $this->properties->get($new->propertyId);
            if ($property === null) {
                return NotFound::property($new->propertyId);
            }
        }
        $label = Input::label($new->label, ['input', 'label']);
        $type = Input::type($new->type, ['input', 'type']);
        $amount = Input::amount($new->amount, ['input', 'amount']);
        $first = Input::month($new->firstMonth, ['input', 'firstMonth']);
        $last = $new->lastMonth === null ? null : Input::month($new->lastMonth, ['input', 'lastMonth']);
        $currency = Input::currency($new->currency, ['input', 'currency']);
        $frequency = Input::frequency($new->frequency, ['input', 'frequency']);
        foreach ([$label, $type, $amount, $first, $last, $currency, $frequency] as $value) {
            if ($value instanceof InvalidInput) {
                return $value;
            }
        }
        if (
            !is_string($label) || !$type instanceof BillType || !is_int($amount) || !$first instanceof Month
            || !$frequency instanceof Frequency
        ) {
            return new InvalidInput('INVALID_INPUT', ['input'], 'The recurring bill is not complete.');
        }
        if ($last instanceof Month && $last->isBefore($first)) {
            return new InvalidInput('INVALID_MONTH', ['input', 'lastMonth'], 'The last month is not before the first.');
        }
        $recurring = new RecurringBill(
            $this->ids->next(),
            $property?->id,
            $label,
            $type,
            [new RecurringAmount($first, $amount)],
            $first,
            $last instanceof Month ? $last : null,
            is_string($currency) ? $currency : 'HUF',
            $this->clock->now(),
            $frequency,
        );
        $this->recurring->save($recurring);

        return new RecurringView($recurring, $this->views->bills($this->months->make($recurring)));
    }
}
