<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Domain\Bills;
use App\Domain\PersonalIdentifiers;
use App\Domain\Properties;
use App\Domain\RecurringBills;
use App\Domain\Statements;
use App\Domain\Transaction;

/** The stores of one kind (in memory, or PostgreSQL) on one set of data, for the contract test. */
final readonly class Stores
{
    public function __construct(
        public Properties $properties,
        public Bills $bills,
        public RecurringBills $recurring,
        public Statements $statements,
        public Transaction $transaction,
        public PersonalIdentifiers $personal,
    ) {
    }
}
