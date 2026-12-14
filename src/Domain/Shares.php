<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use RuntimeException;

/** Public links to the service's own files, from the platform's shares service. It can be down: that throws. */
interface Shares
{
    /**
     * A link to a file for some days.
     *
     * @return array{url: non-empty-string, expiresAt: ?DateTimeImmutable}
     * @throws RuntimeException
     */
    public function create(string $fileId, int $days): array;
}
