<?php

declare(strict_types=1);

namespace App\Application\Shared;

use App\Domain\BillFiles;
use App\Domain\Parsing\BillText;
use App\Domain\PdfText;
use RuntimeException;

/**
 * A document's text: its bytes from files, read by pdftotext; no text when it is no PDF pdftotext
 * can read, none at all when the file is gone from files (deleted in Drive by hand).
 */
final readonly class ReadDocument
{
    public const string GONE = 'Its document is gone from files';

    public function __construct(private BillFiles $files, private PdfText $pdf)
    {
    }

    /**
     * @return ?BillText null when the file is gone
     * @throws RuntimeException files is down
     */
    public function text(string $fileId): ?BillText
    {
        return $this->files->find($fileId) === null ? null : $this->ofBytes($this->files->bytes($fileId));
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
