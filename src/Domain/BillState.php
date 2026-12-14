<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * Where a bill stands: no property found for it (`UNASSIGNED`), its property known but its fields
 * not read (`UNREADABLE`), or read and complete (`PARSED`).
 */
enum BillState: string
{
    case Unassigned = 'UNASSIGNED';
    case Unreadable = 'UNREADABLE';
    case Parsed = 'PARSED';
}
