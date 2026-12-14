<?php

declare(strict_types=1);

namespace App\Domain;

/** A bill's document in the files service: a PDF, or a photo of a manual bill; its content's SHA-256. */
final readonly class Document
{
    /**
     * @param non-empty-string $fileId the file's id in files (it stays the same when the file moves)
     * @param non-empty-string $path where it is now
     */
    public function __construct(
        public string $fileId,
        public string $path,
        public string $sha256,
        public ?string $mediaType,
    ) {
    }

    /** @param non-empty-string $path */
    public function movedTo(string $path): self
    {
        return new self($this->fileId, $path, $this->sha256, $this->mediaType);
    }

    /** Its file name, the last part of its path. */
    public function name(): string
    {
        $slash = strrpos($this->path, '/');

        return $slash === false ? $this->path : substr($this->path, $slash + 1);
    }
}
