<?php

declare(strict_types=1);

namespace App\Application\ImportBills\Data;

use App\Application\Views\BillView;

/** What a run did: the bills it recorded, and the files it removed as duplicates of a bill kept already. */
final readonly class Imported
{
    /**
     * @param list<BillView> $bills
     * @param list<string> $duplicates the paths removed from the drop folder
     */
    public function __construct(public array $bills, public array $duplicates)
    {
    }
}
