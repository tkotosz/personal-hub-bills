<?php

declare(strict_types=1);

namespace App\Application\ShowCosts\Component;

use App\Application\Shared\Input;
use App\Application\ShowCosts\Data\CostsQuery;
use App\Domain\BillQuery;
use App\Domain\Bills;
use App\Domain\BillState;
use App\Domain\CostGrouping;
use App\Domain\Costs;
use App\Domain\InvalidInput;
use App\Domain\Month;
use App\Domain\Properties;

/** The bills starting in the span of months, added up by the grouping asked for; the bills waiting for their place counted. */
final readonly class AddUpCosts
{
    public function __construct(private Bills $bills, private Properties $properties)
    {
    }

    public function __invoke(CostsQuery $query): Costs|InvalidInput
    {
        $from = Input::month($query->from, ['from']);
        $to = Input::month($query->to, ['to']);
        if ($from instanceof InvalidInput) {
            return $from;
        }
        if ($to instanceof InvalidInput) {
            return $to;
        }
        if ($to->isBefore($from)) {
            return new InvalidInput('INVALID_MONTH', ['to'], 'The last month is before the first.');
        }
        $groupBy = CostGrouping::tryFrom($query->groupBy);
        if ($groupBy === null) {
            return new InvalidInput('INVALID_GROUPING', ['groupBy'], "Not a grouping: $query->groupBy");
        }
        $bills = $this->bills->find(
            new BillQuery(periodFrom: $from->firstDay(), periodTo: $to->lastDay()),
            PHP_INT_MAX,
            0,
        )->bills;
        $names = [];
        foreach ($this->properties->all() as $property) {
            $names[$property->id] = $property->name->asString();
        }

        $unassigned = $this->bills->find(new BillQuery(state: BillState::Unassigned), 1, 0)->totalCount;

        return Costs::of($bills, $from, $to, $groupBy, $names, $unassigned);
    }
}
