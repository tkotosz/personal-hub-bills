<?php

declare(strict_types=1);

namespace App\Application\AddManualBill\Component;

use App\Application\AddManualBill\Data\ManualBill;
use App\Application\Shared\Announce;
use App\Application\Shared\Input;
use App\Application\Views\BillView;
use App\Application\Views\Views;
use App\Domain\Bill;
use App\Domain\BillFields;
use App\Domain\BillFiles;
use App\Domain\BillOrigin;
use App\Domain\Bills;
use App\Domain\BillState;
use App\Domain\BillType;
use App\Domain\Document;
use App\Domain\Ids;
use App\Domain\InvalidInput;
use App\Domain\NotAllowed;
use App\Domain\NotFound;
use App\Domain\Period;
use App\Domain\Properties;
use App\Domain\Transaction;
use Psr\Clock\ClockInterface;

/**
 * The manual bill checked and kept, `PARSED` from the start: its amount is both its total and its
 * amount to pay. With no property it is the owner's own. Its photo, when given, moves to its
 * place's folder; one that is another bill's document already, or that waits in the drop folder
 * (it would be imported), is refused.
 */
final readonly class AddIt
{
    public function __construct(
        private Bills $bills,
        private Properties $properties,
        private BillFiles $files,
        private Announce $announce,
        private Transaction $transaction,
        private Ids $ids,
        private ClockInterface $clock,
        private Views $views,
    ) {
    }

    public function __invoke(ManualBill $manual): BillView|NotFound|InvalidInput|NotAllowed
    {
        $property = null;
        if ($manual->propertyId !== null) {
            $property = $this->properties->get($manual->propertyId);
            if ($property === null) {
                return NotFound::property($manual->propertyId);
            }
        }
        $type = Input::type($manual->type, ['input', 'type']);
        $period = Input::period($manual->periodFrom, $manual->periodTo, ['input']);
        $amount = Input::amount($manual->amount, ['input', 'amount']);
        $label = $manual->label === null ? null : Input::label($manual->label, ['input', 'label']);
        $currency = Input::currency($manual->currency, ['input', 'currency']);
        foreach ([$type, $period, $amount, $label, $currency] as $value) {
            if ($value instanceof InvalidInput) {
                return $value;
            }
        }
        $file = null;
        if ($manual->documentFileId !== null) {
            $file = $this->files->find($manual->documentFileId);
            if ($file === null) {
                return new NotFound($manual->documentFileId, 'No such file in the bills folder');
            }
            if (str_starts_with($file->path, BillFiles::IMPORT . '/')) {
                return new NotAllowed(
                    'DOCUMENT_IN_IMPORT',
                    'The photo is in the drop folder, where it is imported as a bill',
                );
            }
        }
        $document = null;
        if ($file !== null) {
            $sha256 = $file->sha256 ?? hash('sha256', $this->files->bytes($file->id));
            if ($this->bills->withHash($sha256) !== null) {
                return new NotAllowed('DOCUMENT_TAKEN', 'The photo is another bill\'s document already');
            }
            $document = new Document($file->id, $file->path, $sha256, $file->mediaType);
        }
        $now = $this->clock->now();
        $bill = new Bill(
            $this->ids->next(),
            BillOrigin::Manual,
            BillState::Parsed,
            $property?->id,
            new BillFields(
                type: $type instanceof BillType ? $type : null,
                period: $period instanceof Period ? $period : null,
                total: is_int($amount) ? $amount : null,
                amountToPay: is_int($amount) ? $amount : null,
                currency: is_string($currency) ? $currency : 'HUF',
            ),
            [],
            null,
            $document,
            null,
            null,
            is_string($label) ? $label : null,
            null,
            null,
            [],
            $now,
            $now,
            null,
            $property === null,
        );
        $this->transaction->run(function () use ($bill): void {
            $this->bills->save($bill);
            $this->announce->bill($bill, 'added');
        });
        if ($file !== null && $bill->document !== null && !str_starts_with($file->path, $bill->folder() . '/')) {
            $moved = $this->files->moveTo($file, $bill->folder());
            $bill = $bill->withDocument($bill->document->movedTo($moved->path), $now);
            $this->bills->save($bill);
        }

        return $this->views->bill($bill);
    }
}
