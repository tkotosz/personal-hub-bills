<?php

declare(strict_types=1);

namespace App\Application\Shared;

use App\Domain\BillFiles;
use App\Domain\Parsing\BillText;
use App\Domain\PdfText;
use RuntimeException;

/** A document's text: its bytes from files, read by pdftotext; no text when it is no PDF pdftotext can read. */
final readonly class ReadDocument
{
    public function __construct(private BillFiles $files, private PdfText $pdf)
    {
    }

    /** @throws RuntimeException files is down, or the file is gone */
    public function text(string $fileId): BillText
    {
        return $this->ofBytes($this->files->bytes($fileId));
    }

    public function ofBytes(string $bytes): BillText
    {
        try {
            return new BillText($this->pdf->layout($bytes), $this->pdf->raw($bytes));
        } catch (RuntimeException) {
            return BillText::none();
        }
    }
}
