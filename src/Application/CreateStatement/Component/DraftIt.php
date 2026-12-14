<?php

declare(strict_types=1);

namespace App\Application\CreateStatement\Component;

use App\Application\CreateStatement\Data\NewStatement;
use App\Application\Shared\Announce;
use App\Application\Shared\Input;
use App\Application\Shared\StatementContent;
use App\Application\Views\StatementView;
use App\Application\Views\Views;
use App\Domain\Bills;
use App\Domain\Ids;
use App\Domain\InvalidInput;
use App\Domain\Month;
use App\Domain\NotAllowed;
use App\Domain\NotFound;
use App\Domain\Properties;
use App\Domain\Statement;
use App\Domain\Statements;
use App\Domain\StatementStatus;
use App\Domain\StatementTotals;
use App\Domain\Transaction;
use Psr\Clock\ClockInterface;

/**
 * A draft statement of a property for a month, its bills and lines checked; refused when the
 * property has an active statement for that month already (void it first to make another).
 */
final readonly class DraftIt
{
    public function __construct(
        private Properties $properties,
        private Statements $statements,
        private StatementContent $content,
        private Announce $announce,
        private Transaction $transaction,
        private Ids $ids,
        private ClockInterface $clock,
        private Views $views,
        private Bills $bills,
    ) {
    }

    public function __invoke(NewStatement $new): StatementView|NotFound|InvalidInput|NotAllowed
    {
        $property = $this->properties->get($new->propertyId);
        if ($property === null) {
            return NotFound::property($new->propertyId);
        }
        $month = Input::month($new->month, ['input', 'month']);
        if (!$month instanceof Month) {
            return $month;
        }
        $active = $this->statements->activeFor($property->id, $month);
        if ($active !== null) {
            return new NotAllowed(
                'MONTH_TAKEN',
                "The property has a statement for {$month->asString()} already ($active->id, {$active->status->value})",
            );
        }
        $content = $this->content->check($property->id, null, $new->bills, $new->lines);
        if (!is_array($content)) {
            return $content;
        }
        $statement = new Statement(
            $this->ids->next(),
            $property->id,
            $month,
            StatementStatus::Draft,
            $content[0],
            $content[1],
            $new->message === null || trim($new->message) === '' ? null : $new->message,
            $this->clock->now(),
            null,
            null,
            null,
            null,
        );
        $totals = StatementTotals::of($statement, $this->bills->some($statement->billIds()));
        if ($totals instanceof NotAllowed) {
            return $totals;
        }
        $this->transaction->run(function () use ($statement): void {
            $this->statements->save($statement);
            $this->announce->statement($statement, 'created');
        });

        return $this->views->statement($statement);
    }
}
