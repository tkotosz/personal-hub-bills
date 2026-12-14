<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL;

use App\Application\Shared\AddressInput;
use App\Application\Shared\StatementBillInput;
use App\Application\Shared\StatementLineInput;

/**
 * GraphQL's arguments read into the use cases' inputs. GraphQL has checked their types already;
 * these only read them (a missing optional one is null).
 */
final readonly class Arguments
{
    /** @param array<string, mixed> $args */
    public static function string(array $args, string $name): ?string
    {
        return is_string($args[$name] ?? null) ? $args[$name] : null;
    }

    /** @param array<string, mixed> $args */
    public static function int(array $args, string $name): ?int
    {
        return is_int($args[$name] ?? null) ? $args[$name] : null;
    }

    /** @param array<string, mixed> $args */
    public static function bool(array $args, string $name): ?bool
    {
        return is_bool($args[$name] ?? null) ? $args[$name] : null;
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    public static function input(array $args, string $name = 'input'): array
    {
        $input = $args[$name] ?? null;
        if (!is_array($input)) {
            return [];
        }
        $named = [];
        foreach ($input as $key => $value) {
            $named[(string) $key] = $value;
        }

        return $named;
    }

    /**
     * A list of input objects, or null when it is not given.
     *
     * @param array<string, mixed> $args
     * @return list<array<string, mixed>>|null
     */
    public static function inputs(array $args, string $name): ?array
    {
        $list = $args[$name] ?? null;
        if (!is_array($list)) {
            return null;
        }

        return array_values(array_map(
            static fn (mixed $item): array => self::input(['item' => $item], 'item'),
            $list,
        ));
    }

    /** @param array<string, mixed> $address */
    public static function address(array $address): AddressInput
    {
        return new AddressInput(
            self::string($address, 'postcode') ?? '',
            self::string($address, 'city') ?? '',
            self::string($address, 'street') ?? '',
            self::string($address, 'number') ?? '',
            self::string($address, 'floorDoor'),
        );
    }

    /**
     * @param array<string, mixed> $input
     * @return list<StatementBillInput>|null
     */
    public static function statementBills(array $input): ?array
    {
        $bills = self::inputs($input, 'bills');

        return $bills === null ? null : array_map(
            static fn (array $b): StatementBillInput => new StatementBillInput(
                self::string($b, 'billId') ?? '',
                self::string($b, 'charge'),
            ),
            $bills,
        );
    }

    /**
     * @param array<string, mixed> $input
     * @return list<StatementLineInput>|null
     */
    public static function statementLines(array $input): ?array
    {
        $lines = self::inputs($input, 'lines');

        return $lines === null ? null : array_map(
            static fn (array $l): StatementLineInput => new StatementLineInput(
                self::string($l, 'label') ?? '',
                self::int($l, 'amount') ?? 0,
            ),
            $lines,
        );
    }

    /**
     * `first` (1 to 100, 20 by default) and the offset an `after` cursor names (an opaque cursor:
     * the offset, base64; one that is not ours starts from the beginning).
     *
     * @param array<string, mixed> $args
     * @return array{int, int}
     */
    public static function paging(array $args): array
    {
        $first = max(1, min(100, self::int($args, 'first') ?? 20));
        $cursor = self::string($args, 'after') ?? '';
        // false is an answer here, not a failure: a cursor that is not ours
        $after = base64_decode($cursor, true); // @phpstan-ignore theCodingMachineSafe.function
        $offset = is_string($after) && ctype_digit($after) ? (int) $after : 0;

        return [$first, $offset];
    }

    /** The cursor of the page that starts at an offset (paging() reads it). */
    public static function cursor(int $offset): string
    {
        return base64_encode((string) $offset);
    }
}
