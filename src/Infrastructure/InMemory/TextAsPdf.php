<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\PdfText;
use RuntimeException;

/**
 * A stand-in for pdftotext in the application tests: the "PDF" is its own text (a made-up bill
 * written as pdftotext prints it). A file starting with `%BROKEN` cannot be read.
 */
final readonly class TextAsPdf implements PdfText
{
    public function layout(string $pdf): string
    {
        return str_starts_with($pdf, '%BROKEN') ? throw new RuntimeException('Not a PDF') : $pdf;
    }

    public function raw(string $pdf): string
    {
        return $this->layout($pdf);
    }
}
