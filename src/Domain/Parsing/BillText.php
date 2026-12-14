<?php

declare(strict_types=1);

namespace App\Domain\Parsing;

use function Safe\preg_replace;

/**
 * A bill's text, as `pdftotext` gives it: laid out as printed, and raw (in the stream's order,
 * where some amounts are easier to find). Text that is not UTF-8 is cleaned first.
 */
final readonly class BillText
{
    public string $layout;
    public string $raw;

    public function __construct(string $layout, string $raw)
    {
        $this->layout = mb_scrub($layout, 'UTF-8');
        $this->raw = mb_scrub($raw, 'UTF-8');
    }

    /** No text at all: a scanned image, or no PDF. */
    public static function none(): self
    {
        return new self('', '');
    }

    public function isEmpty(): bool
    {
        return preg_replace('/\s+/u', '', $this->layout) === '';
    }
}
