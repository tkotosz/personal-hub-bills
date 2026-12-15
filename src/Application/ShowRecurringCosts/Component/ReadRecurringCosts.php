<?php

declare(strict_types=1);

namespace App\Application\ShowRecurringCosts\Component;

use App\Application\Shared\Input;
use App\Application\Shared\MakeMonths;
use App\Application\ShowRecurringCosts\Data\RecurringCostsQuery;
use App\Application\ShowRecurringCosts\Data\RecurringCostsView;
use App\Domain\InvalidInput;
use App\Domain\Properties;
use App\Domain\RecurringBills;
use App\Domain\RecurringCosts;

/** The recurring bills running in the month (the current one when none is given), with their amount then. */
final readonly class ReadRecurringCosts
{
    public function __construct(
        private RecurringBills $recurring,
        private Properties $properties,
        private MakeMonths $months,
    ) {
    }

    public function __invoke(RecurringCostsQuery $query): RecurringCostsView|InvalidInput
    {
        $month = $query->month === null ? $this->months->currentMonth() : Input::month($query->month, ['month']);
        if ($month instanceof InvalidInput) {
            return $month;
        }
        $names = [];
        foreach ($this->properties->all() as $property) {
            $names[$property->id] = $property->name->asString();
        }

        return new RecurringCostsView(RecurringCosts::of($this->recurring->all(), $month), $names);
    }
}
