<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\Shares;
use RuntimeException;
use Safe\DateTimeImmutable;

/** Share links in memory: for the application tests. `down` makes the shares service unreachable. */
final class InMemoryShares implements Shares
{
    public bool $down = false;

    /** @var array<string, int> days by file id */
    public array $shared = [];

    public function create(string $fileId, int $days): array
    {
        if ($this->down) {
            throw new RuntimeException('shares is down');
        }
        $this->shared[$fileId] = $days;

        return [
            'url' => "https://share.example/$fileId",
            'expiresAt' => new DateTimeImmutable("2027-01-01 +$days days"),
        ];
    }
}
