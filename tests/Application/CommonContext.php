<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Domain\InvalidInput;
use App\Domain\NotAllowed;
use App\Domain\NotFound;
use App\Tests\Support\TestClock;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Webmozart\Assert\Assert;

/** Steps every feature uses: the time, and a use case refusing what it was asked. */
final readonly class CommonContext implements Context
{
    public function __construct(private LastResult $last, private TestClock $clock)
    {
    }

    #[Given('/^today is (\S+) (\S+)$/')]
    public function todayIs(string $day, string $time): void
    {
        $this->clock->set("$day $time");
    }

    #[Then('it is refused with :code')]
    public function refused(string $code): void
    {
        Assert::same($this->code(), $code);
    }

    #[Then('it is refused with :code, saying :words')]
    public function refusedSaying(string $code, string $words): void
    {
        $this->refused($code);
        $error = $this->last->value;
        Assert::true($error instanceof NotAllowed || $error instanceof InvalidInput || $error instanceof NotFound);
        Assert::contains($error->message, $words);
    }

    private function code(): string
    {
        $error = $this->last->value;

        return match (true) {
            $error instanceof InvalidInput, $error instanceof NotAllowed => $error->code,
            $error instanceof NotFound => 'NOT_FOUND',
            default => 'not refused: ' . get_debug_type($error),
        };
    }
}
