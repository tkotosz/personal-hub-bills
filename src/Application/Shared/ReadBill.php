<?php

declare(strict_types=1);

namespace App\Application\Shared;

use App\Domain\Bill;
use App\Domain\BillFields;
use App\Domain\Parsing\BillText;
use App\Domain\Parsing\Parsers;
use App\Domain\PersonalIdentifiers;
use App\Domain\Properties;
use App\Domain\PropertyMatch;
use App\Domain\PropertyMatcher;
use Psr\Clock\ClockInterface;
use RuntimeException;

/**
 * A bill's document read with the current parsers: the parser that recognizes it, the numbers and
 * the place-of-use address it finds, the property they match, and the fields it reads (the ones
 * corrected by hand kept).
 */
final readonly class ReadBill
{
    public function __construct(
        private Parsers $parsers,
        private PropertyMatcher $matcher,
        private Properties $properties,
        private PersonalIdentifiers $personal,
        private ClockInterface $clock,
    ) {
    }

    /**
     * The bill as its text identifies it: its numbers and place-of-use address, its provider and
     * type, and the property found by them, or the owner's own (neither: it stays unassigned, with
     * the reason).
     *
     * @throws RuntimeException the store is down
     */
    public function identify(Bill $bill, BillText $text): IdentifiedBill
    {
        $parser = $this->parsers->find($text);
        if ($parser === null) {
            $reason = $text->isEmpty() ? 'No text in it (a scanned image?)' : 'No parser knows this bill';

            return new IdentifiedBill(
                $bill->read(new BillFields(), $reason, null, $this->clock->now()),
                PropertyMatch::none($reason),
            );
        }
        $found = $parser->identify($text);
        $match = $this->matcher->match(
            $found->numbers,
            $found->placeAddress,
            $this->properties->all(),
            $this->properties->identifiers(),
            $this->personal->all(),
        );
        $identified = $bill->identified($found->numbers, $found->placeAddress)
            ->read(
                new BillFields(provider: $found->provider, type: $found->type),
                $match->reason,
                self::named($parser->name(), $parser->version()),
                $this->clock->now(),
            );

        return new IdentifiedBill($identified, $match);
    }

    /** The bill's fields read (its place known), and its state settled from them. */
    public function read(Bill $bill, BillText $text): Bill
    {
        $now = $this->clock->now();
        if ($text->isEmpty()) {
            return $bill->read(new BillFields(), 'No text in it (a scanned image?)', null, $now);
        }
        $parser = $this->parsers->find($text);
        if ($parser === null) {
            return $bill->read(new BillFields(), 'No parser knows this bill', null, $now);
        }

        return $bill->read($parser->read($text), null, self::named($parser->name(), $parser->version()), $now);
    }

    private static function named(string $name, int $version): string
    {
        return "$name $version";
    }
}
