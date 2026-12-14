<?php

declare(strict_types=1);

namespace App\Application\ShowBill\Component;

use App\Application\Shared\ById;
use App\Application\Views\BillView;
use App\Application\Views\Views;
use App\Domain\Bills;
use App\Domain\NotFound;

/** A bill by its id. */
final readonly class FindBill
{
    public function __construct(private Bills $bills, private Views $views)
    {
    }

    public function __invoke(ById $ref): BillView|NotFound
    {
        $bill = $this->bills->get($ref->id);

        return $bill === null ? NotFound::bill($ref->id) : $this->views->bill($bill);
    }
}
