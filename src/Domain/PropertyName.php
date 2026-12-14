<?php

declare(strict_types=1);

namespace App\Domain;

/** What the owner calls a property ("Home", "Flat on Main Street"): 1 to 100 characters, not only spaces. */
final readonly class PropertyName
{
    /** @param non-empty-string $name */
    private function __construct(private string $name)
    {
    }

    public static function from(string $name): self|InvalidInput
    {
        $name = trim($name);

        return $name === '' || mb_strlen($name) > 100
            ? new InvalidInput('INVALID_NAME', ['name'], 'A property name is 1 to 100 characters.')
            : new self($name);
    }

    /** The same name, case ignored: two properties cannot have it. */
    public function equals(self $other): bool
    {
        return mb_strtolower($this->name) === mb_strtolower($other->name);
    }

    /** @return non-empty-string */
    public function asString(): string
    {
        return $this->name;
    }
}
