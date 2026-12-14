<?php

declare(strict_types=1);

namespace App\Application\UpdateProperty\Component;

use App\Application\Shared\Announce;
use App\Application\Shared\PropertyNames;
use App\Application\UpdateProperty\Data\PropertyChange;
use App\Application\Views\PropertyView;
use App\Application\Views\Views;
use App\Domain\BillQuery;
use App\Domain\Bills;
use App\Domain\InvalidInput;
use App\Domain\NotAllowed;
use App\Domain\NotFound;
use App\Domain\Properties;
use App\Domain\PropertyName;
use App\Domain\Statement;
use App\Domain\StatementQuery;
use App\Domain\Statements;
use App\Domain\Transaction;

/**
 * The name or the address changed (a rename moves no file: folders are named by id). Its bills'
 * and statements' search documents carry its name: they are sent again.
 */
final readonly class ChangeProperty
{
    public function __construct(
        private Properties $properties,
        private PropertyNames $names,
        private Bills $bills,
        private Statements $statements,
        private Announce $announce,
        private Transaction $transaction,
        private Views $views,
    ) {
    }

    public function __invoke(PropertyChange $change): PropertyView|NotFound|InvalidInput|NotAllowed
    {
        $property = $this->properties->get($change->id);
        if ($property === null) {
            return NotFound::property($change->id);
        }
        $name = $change->name === null ? $property->name : PropertyName::from($change->name);
        if ($name instanceof InvalidInput) {
            return $name;
        }
        $address = $change->address === null ? $property->address : $change->address->parse();
        if ($address instanceof InvalidInput) {
            return $address;
        }
        $taken = $this->names->taken($name, $property->id);
        if ($taken !== null) {
            return $taken;
        }
        $changed = $property->changed($name, $address);
        $this->transaction->run(function () use ($changed, $property): void {
            $this->properties->save($changed);
            if ($changed->name->asString() === $property->name->asString()) {
                return;
            }
            foreach ($this->bills->find(new BillQuery(propertyId: $property->id), PHP_INT_MAX, 0)->bills as $bill) {
                $this->announce->document($bill);
            }
            $statements = $this->statements->find(new StatementQuery(propertyId: $property->id), PHP_INT_MAX, 0);
            array_map(fn (Statement $s) => $this->announce->statement($s, null), $statements->statements);
        });

        return $this->views->property($changed);
    }
}
