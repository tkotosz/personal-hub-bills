<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;

/** Several files in one ZIP archive. */
interface Archives
{
    /**
     * @param array<string, string> $files the bytes by file name
     * @throws RuntimeException
     */
    public function zip(array $files): string;
}
