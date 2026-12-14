<?php

declare(strict_types=1);

namespace App\Application\DeleteBill;

use App\Application\DeleteBill\Component\DeleteIt;
use App\Application\Shared\ById;
use App\Application\Views\BillView;
use App\Domain\NotAllowed;
use App\Domain\NotFound;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: a bill deleted (the bill as it was is the answer). */
final readonly class DeleteBill
{
    /** @return Pipeline<ById, BillView, NotFound|NotAllowed|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ById::class, 'Delete bill')
            ->pipe(DeleteIt::class);
    }
}
