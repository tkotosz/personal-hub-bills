<?php

declare(strict_types=1);

namespace App\Application\CorrectBill;

use App\Application\CorrectBill\Component\CorrectIt;
use App\Application\CorrectBill\Data\Correction;
use App\Application\Views\BillView;
use App\Domain\InvalidInput;
use App\Domain\NotAllowed;
use App\Domain\NotFound;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: a bill's fields corrected by hand. */
final readonly class CorrectBill
{
    /** @return Pipeline<Correction, BillView, NotFound|InvalidInput|NotAllowed|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(Correction::class, 'Correct bill')
            ->pipe(CorrectIt::class);
    }
}
