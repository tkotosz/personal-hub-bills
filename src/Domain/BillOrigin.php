<?php

declare(strict_types=1);

namespace App\Domain;

/** How a bill came in: a document imported from the drop folder, entered by hand, or made by a recurring bill. */
enum BillOrigin: string
{
    case Imported = 'IMPORTED';
    case Manual = 'MANUAL';
    case Recurring = 'RECURRING';
}
