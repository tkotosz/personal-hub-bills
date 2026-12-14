<?php

declare(strict_types=1);

namespace App\Domain;

/** A statement is a draft until sent; sent, it can be paid or voided (a mistake found later). */
enum StatementStatus: string
{
    case Draft = 'DRAFT';
    case Sent = 'SENT';
    case Paid = 'PAID';
    case Void = 'VOID';
}
