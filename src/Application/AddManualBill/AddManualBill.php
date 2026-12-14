<?php

declare(strict_types=1);

namespace App\Application\AddManualBill;

use App\Application\AddManualBill\Component\AddIt;
use App\Application\AddManualBill\Data\ManualBill;
use App\Application\Views\BillView;
use App\Domain\InvalidInput;
use App\Domain\NotAllowed;
use App\Domain\NotFound;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: a bill with no PDF entered by hand. */
final readonly class AddManualBill
{
    /** @return Pipeline<ManualBill, BillView, NotFound|InvalidInput|NotAllowed|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ManualBill::class, 'Add manual bill')
            ->pipe(AddIt::class);
    }
}
