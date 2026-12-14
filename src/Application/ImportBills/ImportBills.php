<?php

declare(strict_types=1);

namespace App\Application\ImportBills;

use App\Application\ImportBills\Component\ImportWaiting;
use App\Application\ImportBills\Data\Imported;
use App\Application\ImportBills\Data\ImportRun;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: the files waiting in the drop folder (`bills/import/`) imported as bills. */
final readonly class ImportBills
{
    /** @return Pipeline<ImportRun, Imported, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ImportRun::class, 'Import bills')
            ->pipe(ImportWaiting::class);
    }
}
