<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;

/**
 * The service's folder in the platform's files service: `bills/import/` (the drop folder),
 * `bills/unknown/`, `bills/personal/` (the owner's own bills), `bills/<property id>/`,
 * `bills/statements/<property id>/`. It can be down, as a service can: that throws.
 */
interface BillFiles
{
    public const string IMPORT = 'bills/import';
    public const string UNKNOWN = 'bills/unknown';
    public const string PERSONAL = 'bills/personal';

    /**
     * The files waiting in the drop folder (and folders below it), oldest path first.
     *
     * @return list<StoredFile>
     * @throws RuntimeException
     */
    public function waiting(): array;

    /**
     * A file by its id, wherever it is now; null when it is gone.
     *
     * @throws RuntimeException
     */
    public function find(string $fileId): ?StoredFile;

    /**
     * A file's bytes, by its id.
     *
     * @throws RuntimeException it is gone, or files is down
     */
    public function bytes(string $fileId): string;

    /**
     * Moves a file into a folder, its name kept (`name (2).pdf` when the name is taken there).
     *
     * @return StoredFile where it is now
     * @throws RuntimeException
     */
    public function moveTo(StoredFile $file, string $folder): StoredFile;

    /**
     * Deletes a file (files keeps it restorable for 30 days).
     *
     * @throws RuntimeException
     */
    public function delete(StoredFile $file): void;

    /**
     * Writes a file, replacing one at the path.
     *
     * @throws RuntimeException
     */
    public function put(string $path, string $bytes, string $mediaType): StoredFile;
}
