<?php

declare(strict_types=1);

namespace App\Domain;

/** A file in the platform's files service. */
final readonly class StoredFile
{
    /**
     * @param non-empty-string $id it stays the same when the file moves
     * @param non-empty-string $path
     * @param ?string $sha256 its content's SHA-256, when files said it
     */
    public function __construct(
        public string $id,
        public string $path,
        public ?string $mediaType,
        public ?string $sha256 = null,
    )
    {
    }

    public function name(): string
    {
        $slash = strrpos($this->path, '/');

        return $slash === false ? $this->path : substr($this->path, $slash + 1);
    }
}
