<?php

declare(strict_types=1);

namespace App\Infrastructure\Pdf;

use App\Domain\PdfText;
use RuntimeException;
use Safe\Exceptions\FilesystemException;
use Symfony\Component\Process\Exception\ExceptionInterface;
use Symfony\Component\Process\Process;

use function Safe\file_put_contents;
use function Safe\tempnam;
use function Safe\unlink;

/** A PDF's text from poppler's `pdftotext` (in the image), the PDF written to /tmp for it and removed after. */
final readonly class Pdftotext implements PdfText
{
    public function layout(string $pdf): string
    {
        return $this->text($pdf, '-layout');
    }

    public function raw(string $pdf): string
    {
        return $this->text($pdf, '-raw');
    }

    private function text(string $pdf, string $mode): string
    {
        try {
            $file = tempnam(sys_get_temp_dir(), 'bill');
            file_put_contents($file, $pdf);
            try {
                $process = new Process(['pdftotext', $mode, $file, '-'], timeout: 30);
                $process->run();
                if (!$process->isSuccessful()) {
                    throw new RuntimeException('pdftotext could not read the PDF: ' . trim($process->getErrorOutput()));
                }

                return $process->getOutput();
            } finally {
                unlink($file);
            }
        } catch (ExceptionInterface | FilesystemException $exception) {
            throw new RuntimeException('The PDF could not be read: ' . $exception->getMessage(), 0, $exception);
        }
    }
}
