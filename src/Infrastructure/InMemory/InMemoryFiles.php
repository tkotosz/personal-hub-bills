<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\BillFiles;
use App\Domain\StoredFile;
use RuntimeException;

/**
 * The service's folder of files in memory: for the application tests, which drop files into it
 * (`drop()`) and look where they went (`pathOf()`). Names clash as files' do: `name (2).pdf`.
 */
final class InMemoryFiles implements BillFiles
{
    /** @var array<non-empty-string, array{path: non-empty-string, bytes: string, mediaType: ?string}> by id */
    private array $files = [];

    private int $next = 0;

    /** A file put into the drop folder (or anywhere: a full path), as the owner or Claude puts one. */
    public function drop(string $name, string $bytes, ?string $mediaType = 'application/pdf'): StoredFile
    {
        $path = str_contains($name, '/') ? $name : self::IMPORT . "/$name";

        return $this->put($path, $bytes, $mediaType ?? 'application/octet-stream');
    }

    /** Where a file is now, or null when it is deleted. */
    public function pathOf(string $fileId): ?string
    {
        return $this->files[$fileId]['path'] ?? null;
    }

    /** @return list<string> every path, in order */
    public function paths(): array
    {
        $paths = array_values(array_map(static fn (array $f): string => $f['path'], $this->files));
        sort($paths);

        return $paths;
    }

    public function waiting(): array
    {
        $waiting = [];
        foreach ($this->files as $id => $file) {
            if (str_starts_with($file['path'], self::IMPORT . '/')) {
                $waiting[] = new StoredFile($id, $file['path'], $file['mediaType'], hash('sha256', $file['bytes']));
            }
        }
        usort($waiting, static fn (StoredFile $a, StoredFile $b): int => strcmp($a->path, $b->path));

        return $waiting;
    }

    public function find(string $fileId): ?StoredFile
    {
        $file = $this->files[$fileId] ?? null;

        return $file === null || $fileId === ''
            ? null
            : new StoredFile($fileId, $file['path'], $file['mediaType'], hash('sha256', $file['bytes']));
    }

    public function bytes(string $fileId): string
    {
        return ($this->files[$fileId] ?? throw new RuntimeException("No file $fileId"))['bytes'];
    }

    public function moveTo(StoredFile $file, string $folder): StoredFile
    {
        $had = $this->files[$file->id] ?? throw new RuntimeException("No file $file->id");
        $name = $file->name();
        $path = "$folder/$name";
        $dot = strrpos($name, '.');
        [$stem, $extension] = $dot === false ? [$name, ''] : [substr($name, 0, $dot), substr($name, $dot)];
        for ($n = 2; $this->taken($path, $file->id); ++$n) {
            $path = "$folder/$stem ($n)$extension";
        }
        $this->files[$file->id] = ['path' => $path, 'bytes' => $had['bytes'], 'mediaType' => $had['mediaType']];

        return new StoredFile($file->id, $path, $had['mediaType'], hash('sha256', $had['bytes']));
    }

    public function delete(StoredFile $file): void
    {
        unset($this->files[$file->id]);
    }

    public function put(string $path, string $bytes, string $mediaType): StoredFile
    {
        if ($path === '') {
            throw new RuntimeException('No path');
        }
        foreach ($this->files as $id => $file) {
            if ($file['path'] === $path) {
                unset($this->files[$id]);
            }
        }
        $id = sprintf('file-%04d', ++$this->next);
        $this->files[$id] = ['path' => $path, 'bytes' => $bytes, 'mediaType' => $mediaType];

        return new StoredFile($id, $path, $mediaType, hash('sha256', $bytes));
    }

    private function taken(string $path, string $exceptId): bool
    {
        foreach ($this->files as $id => $file) {
            if ($id !== $exceptId && $file['path'] === $path) {
                return true;
            }
        }

        return false;
    }
}
