<?php

declare(strict_types=1);

namespace App\Domain;

use Normalizer;

use function Safe\preg_replace;
use function Safe\preg_split;

/**
 * Text cut into words for loose comparison: lower case, accents folded (`Fő utca` → `fo`, `utca`),
 * punctuation left out (`12/A.` → `12`, `a`).
 */
final readonly class Words
{
    /** @return list<string> */
    public static function of(string $text): array
    {
        $decomposed = Normalizer::normalize(mb_strtolower($text), Normalizer::FORM_D);
        $folded = preg_replace('/\p{Mn}+/u', '', is_string($decomposed) ? $decomposed : mb_strtolower($text));
        // digits and letters side by side are two words: `12a` is `12`, `a`
        $spaced = preg_replace('/(?<=\d)(?=\p{L})|(?<=\p{L})(?=\d)/u', ' ', $folded);

        return array_values(array_filter(
            preg_split('/[^\p{L}\p{N}]+/u', $spaced),
            static fn (string $word): bool => $word !== '',
        ));
    }
}
