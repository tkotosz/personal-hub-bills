<?php

declare(strict_types=1);

namespace App\Application\ImportBills\Component;

use App\Application\ImportBills\Data\Imported;
use App\Application\ImportBills\Data\ImportRun;
use App\Application\Shared\Announce;
use App\Application\Shared\ReadBill;
use App\Application\Shared\ReadDocument;
use App\Application\Views\Views;
use App\Domain\Bill;
use App\Domain\BillFields;
use App\Domain\BillFiles;
use App\Domain\BillOrigin;
use App\Domain\Bills;
use App\Domain\BillState;
use App\Domain\Document;
use App\Domain\Ids;
use App\Domain\MatchedBy;
use App\Domain\Parsing\BillText;
use App\Domain\Parsing\Parsers;
use App\Domain\Properties;
use App\Domain\StoredFile;
use App\Domain\Transaction;
use Psr\Clock\ClockInterface;
use RuntimeException;

/**
 * Each file waiting in the drop folder imported (bills-plan.md, section 4):
 *
 * 1. a document whose content is known already is a duplicate: removed from the folder (the
 *    same file found again, after a run stopped before moving it, is moved now); so is a bill
 *    whose provider and number are known (the same bill as another file: from the provider's
 *    email and from its website, the bytes differ);
 * 2. its text read, the parser that knows it found, its numbers and place-of-use address;
 * 3. its property matched by them (a match by address teaches the property its identifiers);
 * 4. no place: recorded `UNASSIGNED`, moved to `bills/unknown/`; a property or the owner's own (a
 *    bill with no place of use whose customer, contract or payer number is known from their own
 *    bills): its fields read (`PARSED`, or `UNREADABLE` with the reason), moved to
 *    `bills/<property id>/` or `bills/personal/`.
 *
 * Every file gets a record, so nothing is left in a folder unseen. The bill is recorded before
 * its file moves (by its file id, which a move keeps), so a run that stops between the two
 * finishes the move the next time. A file that fails (gone meanwhile, files or the database down
 * for a moment) is left for the next run and named in the answer; the others go on.
 */
final readonly class ImportWaiting
{
    public function __construct(
        private BillFiles $files,
        private Bills $bills,
        private Properties $properties,
        private ReadDocument $document,
        private ReadBill $reader,
        private Announce $announce,
        private Transaction $transaction,
        private Ids $ids,
        private Parsers $parsers,
        private ClockInterface $clock,
        private Views $views,
    ) {
    }

    public function __invoke(ImportRun $run): Imported
    {
        $imported = [];
        $duplicates = [];
        $failed = [];
        foreach ($this->files->waiting() as $file) {
            try {
                $bill = $this->import($file);
            } catch (RuntimeException $exception) {
                $failed[] = "$file->path: {$exception->getMessage()}";
                continue;
            }
            if ($bill === null) {
                $duplicates[] = $file->path;
            } else {
                $imported[] = $bill;
            }
        }

        return new Imported($this->views->bills($imported), $duplicates, $failed);
    }

    /**
     * @return ?Bill the file's bill, or null when it was a duplicate (removed)
     * @throws RuntimeException
     */
    private function import(StoredFile $file): ?Bill
    {
        $bytes = $this->files->bytes($file->id);
        $sha256 = hash('sha256', $bytes);
        $known = $this->bills->withHash($sha256);
        if ($known !== null && $known->document?->fileId === $file->id) {
            return $this->file($known, $file);
        }
        $text = $this->document->ofBytes($bytes);
        if ($known !== null || $this->numbered($text) !== null) {
            $this->files->delete($file);

            return null;
        }

        return $this->file($this->record($file, $sha256, $text), $file);
    }

    /** The bill kept already under the provider and number this text reads as, if any. */
    private function numbered(BillText $text): ?Bill
    {
        $fields = $this->parsers->find($text)?->read($text);

        return $fields?->provider === null || $fields->number === null
            ? null
            : $this->bills->withNumber($fields->provider, $fields->number);
    }

    private function record(StoredFile $file, string $sha256, BillText $text): Bill
    {
        $now = $this->clock->now();
        $new = new Bill(
            $this->ids->next(),
            BillOrigin::Imported,
            BillState::Unassigned,
            null,
            new BillFields(),
            [],
            null,
            new Document($file->id, $file->path, $sha256, $file->mediaType),
            null,
            null,
            null,
            null,
            null,
            [],
            $now,
            $now,
        );
        $identified = $this->reader->identify($new, $text);
        $bill = $identified->bill;
        $propertyId = $identified->match->propertyId;
        if ($propertyId !== null) {
            $bill = $this->reader->read($bill->assignedTo($propertyId, $now), $text);
        } elseif ($identified->match->personal) {
            $bill = $this->reader->read($bill->keptPersonal($now), $text);
        }
        $this->transaction->run(function () use ($bill, $identified, $now): void {
            $this->bills->save($bill);
            if ($identified->match->by === MatchedBy::Address && $bill->propertyId !== null) {
                $this->properties->learn($bill->propertyId, $bill->placeNumbers(), $now);
            }
            $this->announce->bill($bill, 'imported');
        });

        return $bill;
    }

    /** The bill's file moved from the drop folder to its place's folder, or to `bills/unknown/`. */
    private function file(Bill $bill, StoredFile $file): Bill
    {
        $moved = $this->files->moveTo($file, $bill->folder());
        if ($bill->document === null || $bill->document->path === $moved->path) {
            return $bill;
        }
        $filed = $bill->withDocument($bill->document->movedTo($moved->path), $this->clock->now());
        $this->bills->save($filed);

        return $filed;
    }
}
