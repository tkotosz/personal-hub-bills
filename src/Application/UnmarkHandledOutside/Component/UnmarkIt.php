<?php

declare(strict_types=1);

namespace App\Application\UnmarkHandledOutside\Component;

use App\Application\Shared\ById;
use App\Application\Views\BillView;
use App\Application\Views\Views;
use App\Domain\Bills;
use App\Domain\NotFound;
use Psr\Clock\ClockInterface;

/** A bill marked by mistake back among the bills to pass on. Unmarked already: kept as it is. */
final readonly class UnmarkIt
{
    public function __construct(private Bills $bills, private ClockInterface $clock, private Views $views)
    {
    }

    public function __invoke(ById $ref): BillView|NotFound
    {
        $bill = $this->bills->get($ref->id);
        if ($bill === null) {
            return NotFound::bill($ref->id);
        }
        if ($bill->handledOutside !== null) {
            $bill = $bill->backInTheHub($this->clock->now());
            $this->bills->save($bill);
        }

        return $this->views->bill($bill);
    }
}
