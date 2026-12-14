<?php

declare(strict_types=1);

namespace App\Application\ShowBill;

use App\Application\Shared\ById;
use App\Application\ShowBill\Component\FindBill;
use App\Application\Views\BillView;
use App\Domain\NotFound;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: one bill. */
final readonly class ShowBill
{
    /** @return Pipeline<ById, BillView, NotFound|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ById::class, 'Show bill')
            ->pipe(FindBill::class);
    }
}
