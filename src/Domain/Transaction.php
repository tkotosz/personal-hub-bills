<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;

/**
 * Changes that are saved together or not at all: the stores' writes and the events they cause.
 * Work inside an open transaction (the event consumer's) joins it.
 */
interface Transaction
{
    /**
     * @template T
     * @param callable(): T $work
     * @return T
     * @throws RuntimeException the store is down; nothing of the work is saved
     */
    public function run(callable $work): mixed;
}
