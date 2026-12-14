<?php

declare(strict_types=1);

namespace App\Application\ImportBills\Data;

use App\Application\Views\BillView;

/**
 * What a run did: the bills it recorded, the files it removed as duplicates of a bill kept
 * already, and the files it could not import this time (with the reason; the next run tries again).
 */
final readonly class Imported
{
    /**
     * @param list<BillView> $bills
     * @param list<string> $duplicates the paths removed from the drop folder
     * @param list<string> $failed `<path>: <reason>`
     */
    public function __construct(public array $bills, public array $duplicates, public array $failed = [])
    {
    }
}
