<?php

declare(strict_types=1);

namespace App\Domain;

/** A regular bill, a partial bill (one of several before a settlement), or a settlement squaring up a longer period. */
enum BillKind: string
{
    case Regular = 'REGULAR';
    case Partial = 'PARTIAL';
    case Settlement = 'SETTLEMENT';
}
