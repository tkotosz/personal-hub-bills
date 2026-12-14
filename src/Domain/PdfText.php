<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;

/** A PDF's text, as `pdftotext` gives it: laid out as printed, or raw (in the stream's order). */
interface PdfText
{
    /** @throws RuntimeException the file is no PDF it can read */
    public function layout(string $pdf): string;

    /** @throws RuntimeException the file is no PDF it can read */
    public function raw(string $pdf): string;
}
