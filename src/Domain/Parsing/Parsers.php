<?php

declare(strict_types=1);

namespace App\Domain\Parsing;

/**
 * Every parser, in the order they are asked. A new provider's layout is a new parser here, with
 * made-up test bills (tests/Support/MadeUpBills.php).
 */
final readonly class Parsers
{
    /** @var list<Parser> */
    private array $parsers;

    public function __construct()
    {
        // District heating bills also mention water ("közvetített víziközmű-szolgáltatás"): asked first.
        $this->parsers = [new HvszHeating(), new AlfoldvizWater(), new MvmGas(), new MvmElectricity()];
    }

    /** The parser that recognizes the bill, or null when none does. */
    public function find(BillText $text): ?Parser
    {
        if ($text->isEmpty()) {
            return null;
        }
        foreach ($this->parsers as $parser) {
            if ($parser->recognizes($text)) {
                return $parser;
            }
        }

        return null;
    }

    /** A parser by its name (as a bill keeps it), or null. */
    public function named(string $name): ?Parser
    {
        foreach ($this->parsers as $parser) {
            if ($parser->name() === $name) {
                return $parser;
            }
        }

        return null;
    }
}
