<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/** A public link (shares service) to the ZIP of a statement's documents. */
final readonly class ShareLink
{
    /**
     * @param non-empty-string $url
     * @param non-empty-string $fileId the ZIP in files
     */
    public function __construct(
        public string $url,
        public string $fileId,
        public string $path,
        public ?DateTimeImmutable $expiresAt,
    ) {
    }
}
