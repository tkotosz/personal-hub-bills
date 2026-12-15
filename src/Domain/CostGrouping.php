<?php

declare(strict_types=1);

namespace App\Domain;

/** How costs are added up: per month, per bill type, per property (the owner's own as one), per provider. */
enum CostGrouping: string
{
    case Month = 'MONTH';
    case Type = 'TYPE';
    case Property = 'PROPERTY';
    case Provider = 'PROVIDER';
}
