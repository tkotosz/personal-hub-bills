<?php

declare(strict_types=1);

namespace App\Tests\Ports\Pdf;

use App\Infrastructure\Pdf\Pdftotext;
use PHPUnit\Framework\TestCase;
use RuntimeException;

use function Safe\mb_convert_encoding;

/** A port test of pdftotext (in the image): a small PDF's text, and a file that is no PDF. */
final class PdftotextTest extends TestCase
{
    public function testAPdfsText(): void
    {
        $text = new Pdftotext();

        self::assertStringContainsString('Számla összesen: 3 175', $text->layout(self::pdf('Számla összesen: 3 175')));
        self::assertStringContainsString('Számla összesen: 3 175', $text->raw(self::pdf('Számla összesen: 3 175')));
    }

    public function testAFileThatIsNoPdf(): void
    {
        $this->expectException(RuntimeException::class);
        new Pdftotext()->layout('no PDF at all');
    }

    /** A one-page PDF with one line of text (WinAnsi: the Hungarian letters of the test are in it). */
    private static function pdf(string $line): string
    {
        $text = str_replace(
            ['\\', '(', ')'],
            ['\\\\', '\\(', '\\)'],
            mb_convert_encoding($line, 'Windows-1252', 'UTF-8'),
        );
        $stream = "BT /F1 12 Tf 50 750 Td ($text) Tj ET";
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R '
            . '/Resources << /Font << /F1 5 0 R >> >> >>',
            '<< /Length ' . strlen($stream) . " >>\nstream\n$stream\nendstream",
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
        ];
        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $i => $object) {
            $offsets[] = strlen($pdf);
            $pdf .= ($i + 1) . " 0 obj\n$object\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 " . (count($objects) + 1) . "\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }

        return $pdf . 'trailer << /Size ' . (count($objects) + 1) . " /Root 1 0 R >>\nstartxref\n$xref\n%%EOF\n";
    }
}
