<?php

declare(strict_types=1);

namespace App\Tests\Application;

use RuntimeException;

/**
 * What the scenario has done so far: the value or domain error the last use case gave, and the
 * things made, by the names the scenario gave them (a property's name, a bill's file name or
 * label, the statement it is about). Behat makes the container anew for each scenario, so each
 * scenario starts with a new one.
 */
final class LastResult
{
    /** the value or domain error the last use case gave; null before any use case ran */
    public mixed $value = null;

    /** @var array<string, string> property ids by name */
    public array $properties = [];

    /** @var array<string, string> bill ids by file name or label */
    public array $bills = [];

    /** the bill "its" means */
    public ?string $billName = null;

    /** the statement "the statement" means */
    public ?string $statementId = null;

    /** @var array<string, string> recurring bill ids by label */
    public array $recurring = [];

    /** @var array<string, string> file ids by name, of files the owner put somewhere */
    public array $files = [];

    public function property(string $name): string
    {
        return $this->properties[$name] ?? throw new RuntimeException("No property $name in this scenario");
    }

    public function bill(string $name): string
    {
        return $this->bills[$name] ?? throw new RuntimeException("No bill $name in this scenario");
    }

    public function statement(): string
    {
        return $this->statementId ?? throw new RuntimeException('No statement in this scenario');
    }
}
