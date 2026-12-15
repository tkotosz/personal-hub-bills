<?php

declare(strict_types=1);

namespace App\Application\ListBills\Component;

use App\Application\ListBills\Data\BillsQuery;
use App\Application\Shared\Input;
use App\Application\Views\BillList;
use App\Application\Views\Views;
use App\Domain\BillQuery;
use App\Domain\Bills;
use App\Domain\BillState;
use App\Domain\BillType;
use App\Domain\Day;
use App\Domain\InvalidInput;

/** The bills the filters ask for, the latest usage period first. */
final readonly class ReadBills
{
    public function __construct(private Bills $bills, private Views $views)
    {
    }

    public function __invoke(BillsQuery $query): BillList|InvalidInput
    {
        $state = $query->state === null ? null : Input::state($query->state, ['filter', 'state']);
        $type = $query->type === null ? null : Input::type($query->type, ['filter', 'type']);
        $from = $query->periodFrom === null ? null : Input::day($query->periodFrom, ['filter', 'periodFrom']);
        $to = $query->periodTo === null ? null : Input::day($query->periodTo, ['filter', 'periodTo']);
        foreach ([$state, $type, $from, $to] as $value) {
            if ($value instanceof InvalidInput) {
                return $value;
            }
        }
        $page = $this->bills->find(new BillQuery(
            $query->propertyId,
            $state instanceof BillState ? $state : null,
            $type instanceof BillType ? $type : null,
            $query->provider,
            $from instanceof Day ? $from : null,
            $to instanceof Day ? $to : null,
            $query->inStatement,
            $query->personal,
        ), $query->first, $query->offset);

        return new BillList($this->views->bills($page->bills), $page->hasNextPage, $page->totalCount);
    }
}
