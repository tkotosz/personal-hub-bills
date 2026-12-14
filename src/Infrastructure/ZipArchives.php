<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\Archives;
use RuntimeException;
use Safe\Exceptions\FilesystemException;
use ZipArchive;

use function Safe\file_get_contents;
use function Safe\tempnam;
use function Safe\unlink;

/** ZIP archives made with PHP's zip extension, in /tmp (removed after). */
final readonly class ZipArchives implements Archives
{
    public function zip(array $files): string
    {
        try {
            $path = tempnam(sys_get_temp_dir(), 'zip');
            try {
                $zip = new ZipArchive();
                if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
                    throw new RuntimeException('The ZIP could not be made');
                }
                foreach ($files as $name => $bytes) {
                    $zip->addFromString($name, $bytes);
                }
                $zip->close();

                return file_get_contents($path);
            } finally {
                unlink($path);
            }
        } catch (FilesystemException $exception) {
            throw new RuntimeException('The ZIP could not be made: ' . $exception->getMessage(), 0, $exception);
        }
    }
}
