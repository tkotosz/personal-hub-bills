<?php

declare(strict_types=1);

namespace App\Application\AddManualBill\Data;

/**
 * A bill with no PDF, as given (a share of a shared cost written on a note): its property, type,
 * usage period, amount, an optional label and an optional photo (a file in the service's folder of
 * files, outside the drop folder) as its document.
 */
final readonly class ManualBill
{
    public function __construct(
        public string $propertyId,
        public string $type,
        public string $periodFrom,
        public string $periodTo,
        public int $amount,
        public ?string $label,
        public ?string $documentFileId,
        public string $currency = 'HUF',
    ) {
    }
}
