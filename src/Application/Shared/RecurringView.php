<?php

declare(strict_types=1);

namespace App\Application\Shared;

use App\Application\Views\BillView;
use App\Domain\RecurringBill;

/** A recurring bill, and the bills a change of it made or removed. */
final readonly class RecurringView
{
    /**
     * @param list<BillView> $made
     * @param list<string> $removed ids of the bills removed (made for months after its end)
     */
    public function __construct(public RecurringBill $recurring, public array $made, public array $removed = [])
    {
    }
}
