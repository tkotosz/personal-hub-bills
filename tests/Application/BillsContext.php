<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\AddManualBill\AddManualBill;
use App\Application\AddManualBill\Data\ManualBill;
use App\Application\AssignBill\AssignBill;
use App\Application\AssignBill\Data\Assignment;
use App\Application\CorrectBill\CorrectBill;
use App\Application\CorrectBill\Data\Correction;
use App\Application\DeleteBill\DeleteBill;
use App\Application\ImportBills\Data\Imported;
use App\Application\ImportBills\Data\ImportRun;
use App\Application\ImportBills\ImportBills;
use App\Application\ListBills\Data\BillsQuery;
use App\Application\ListBills\ListBills;
use App\Application\MarkHandledOutside\Data\HandledOutsideMarking;
use App\Application\MarkHandledOutside\MarkHandledOutside;
use App\Application\ReparseBills\Data\Reparse;
use App\Application\ReparseBills\Data\Reparsed;
use App\Application\ReparseBills\ReparseBills;
use App\Application\Shared\ById;
use App\Application\ShowBill\ShowBill;
use App\Application\UnmarkHandledOutside\UnmarkHandledOutside;
use App\Application\Views\BillList;
use App\Application\Views\BillView;
use App\Domain\Bill;
use App\Domain\BillFields;
use App\Domain\BillFiles;
use App\Domain\BillOrigin;
use App\Domain\Bills;
use App\Domain\BillState;
use App\Domain\BillType;
use App\Domain\Day;
use App\Domain\Document;
use App\Domain\Period;
use App\Infrastructure\InMemory\InMemoryEvents;
use App\Infrastructure\InMemory\InMemoryFiles;
use App\Tests\Support\MadeUpBills;
use App\Tests\Support\TestClock;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

use function Safe\preg_match_all;

/**
 * Steps about bills: their documents arriving in the drop folder, bills entered by hand or set up
 * as they are, and what each bill is after a use case.
 */
final readonly class BillsContext implements Context
{
    private const string KINDS = 'electricity|gas|water|water \(old layout\)|heating|unknown provider';

    public function __construct(
        private Pipelines $pipelines,
        private LastResult $last,
        private InMemoryFiles $files,
        private InMemoryEvents $events,
        private Bills $bills,
        private TestClock $clock,
    ) {
    }

    #[Given('/^"([^"]+)" has these bills:$/')]
    public function hasTheseBills(string $property, TableNode $table): void
    {
        foreach ($table->getColumnsHash() as $row) {
            [$from, $to] = array_map(Day::from(...), explode(' - ', $row['period']));
            Assert::notNull($from);
            Assert::notNull($to);
            $id = self::uuid($row['name']);
            $now = $this->clock->now();
            $this->bills->save(new Bill(
                $id,
                BillOrigin::Manual,
                BillState::Parsed,
                $this->last->property($property),
                new BillFields(
                    type: BillType::from($row['type']),
                    period: Period::from($from, $to),
                    total: (int) $row['total'],
                    amountToPay: (int) $row['to pay'],
                ),
                [],
                null,
                null,
                null,
                null,
                $row['name'],
                null,
                null,
                [],
                $now,
                $now,
            ));
            $this->last->bills[$row['name']] = $id;
        }
    }

    #[Given('/^the (' . self::KINDS . ') bill "([^"]+)" arrived with:$/')]
    #[When('/^the (' . self::KINDS . ') bill "([^"]+)" arrives with:$/')]
    public function arrives(string $kind, string $name, TableNode $fields): void
    {
        $this->drop($name, MadeUpBills::make($kind, self::rows($fields)));
        $this->import();
    }

    #[When('a scanned bill :name arrives')]
    public function aScannedBillArrives(string $name): void
    {
        $this->drop($name, "\n\f\n");
        $this->import();
    }

    #[When('the same document arrives again as :name')]
    public function theSameDocumentArrivesAgain(string $name): void
    {
        $document = $this->view($this->last->billName ?? '')->bill->document;
        Assert::notNull($document);
        $this->drop($name, $this->files->bytes($document->fileId));
        $this->import();
    }

    #[Given('the water bill :name was recorded but its file stayed in the drop folder')]
    public function recordedButNotMoved(string $name): void
    {
        $file = $this->files->drop($name, MadeUpBills::make('water', []));
        $now = $this->clock->now();
        $this->bills->save(new Bill(
            '01a27107-0000-7000-8000-0000000000aa',
            BillOrigin::Imported,
            BillState::Unassigned,
            null,
            new BillFields(),
            [],
            null,
            new Document($file->id, $file->path, hash('sha256', $this->files->bytes($file->id)), 'application/pdf'),
            'No property found for it',
            null,
            null,
            null,
            null,
            [],
            $now,
            $now,
        ));
        $this->last->files[$name] = $file->id;
        $this->last->bills[$name] = '01a27107-0000-7000-8000-0000000000aa';
    }

    #[Given('the document of :bill was deleted from files by hand')]
    public function documentDeletedByHand(string $bill): void
    {
        $file = $this->files->find($this->last->files[$bill] ?? '');
        Assert::notNull($file);
        $this->files->delete($file);
    }

    #[When('the drop folder is imported')]
    public function theDropFolderIsImported(): void
    {
        $this->import();
    }

    #[Given('the owner assigned :bill to :property')]
    #[When('the owner assigns :bill to :property')]
    public function assigns(string $bill, string $property): void
    {
        $this->last->billName = $bill;
        $this->last->value = $this->pipelines->run(
            AssignBill::class,
            new Assignment($this->last->bill($bill), $this->last->property($property)),
        );
    }

    #[Given('the owner kept :bill as personal')]
    #[When('the owner keeps :bill as personal')]
    public function keepsPersonal(string $bill): void
    {
        $this->last->billName = $bill;
        $this->last->value = $this->pipelines->run(AssignBill::class, new Assignment($this->last->bill($bill), null));
    }

    #[Given('the owner corrected :bill with:')]
    #[When('the owner corrects :bill with:')]
    public function corrects(string $bill, TableNode $table): void
    {
        $fields = self::rows($table);
        $int = static fn (string $name): ?int => isset($fields[$name]) ? (int) $fields[$name] : null;
        $this->last->billName = $bill;
        $this->last->value = $this->pipelines->run(CorrectBill::class, new Correction(
            $this->last->bill($bill),
            $fields['provider'] ?? null,
            $fields['type'] ?? null,
            $fields['number'] ?? null,
            $fields['issuedOn'] ?? null,
            $fields['periodFrom'] ?? null,
            $fields['periodTo'] ?? null,
            $fields['dueOn'] ?? null,
            $fields['kind'] ?? null,
            $int('total'),
            $int('amountToPay'),
            $int('balance'),
            $fields['currency'] ?? null,
        ));
    }

    #[When('the owner has :bill read again')]
    public function readAgain(string $bill): void
    {
        $this->last->billName = $bill;
        $this->last->value = $this->pipelines->run(ReparseBills::class, new Reparse($this->last->bill($bill)));
    }

    #[When('the owner has the bills that are not parsed read again')]
    public function readAllAgain(): void
    {
        $this->last->value = $this->pipelines->run(ReparseBills::class, new Reparse(null));
        Assert::isInstanceOf($this->last->value, Reparsed::class);
    }

    #[Given('the owner put the photo :name into :folder')]
    public function putThePhoto(string $name, string $folder): void
    {
        $this->last->files[$name] = $this->files->drop("$folder/$name", "a photo of $name", 'image/jpeg')->id;
    }

    #[When(
        '/^the owner adds a (\w+) bill of "([^"]+)" for (\S+) - (\S+) of (\d+) labeled "([^"]+)" '
        . 'with(?: the photo "([^"]+)"|out a photo)$/',
    )]
    public function addsAManualBill(
        string $type,
        string $property,
        string $from,
        string $to,
        string $amount,
        string $label,
        string $photo = '',
    ): void {
        $this->last->billName = $label;
        $this->last->value = $this->pipelines->run(AddManualBill::class, new ManualBill(
            $this->last->property($property),
            $type,
            $from,
            $to,
            (int) $amount,
            $label,
            $photo === '' ? null : ($this->last->files[$photo] ?? null),
        ));
        if ($this->last->value instanceof BillView) {
            $this->last->bills[$label] = $this->last->value->bill->id;
        }
    }

    #[Given('/^the owner added a personal (\w+) bill for (\S+) - (\S+) of (\d+)(?: ([A-Z]{3}))? labeled "([^"]+)"$/')]
    #[When('/^the owner adds a personal (\w+) bill for (\S+) - (\S+) of (\d+)(?: ([A-Z]{3}))? labeled "([^"]+)"$/')]
    public function addsAPersonalBill(
        string $type,
        string $from,
        string $to,
        string $amount,
        string $currency,
        string $label,
    ): void {
        $this->last->billName = $label;
        $this->last->value = $this->pipelines->run(AddManualBill::class, new ManualBill(
            null,
            $type,
            $from,
            $to,
            (int) $amount,
            $label,
            null,
            $currency === '' ? 'HUF' : $currency,
        ));
        Assert::isInstanceOf($this->last->value, BillView::class);
        $this->last->bills[$label] = $this->last->value->bill->id;
    }

    #[When('the owner deletes :bill')]
    public function deletes(string $bill): void
    {
        $this->last->billName = $bill;
        $this->last->value = $this->pipelines->run(DeleteBill::class, new ById($this->last->bill($bill)));
    }

    #[Given('/^the owner marked (.+) as handled outside the hub: "([^"]+)"$/')]
    #[When('/^the owner marks (.+) as handled outside the hub: "([^"]+)"$/')]
    public function marksHandledOutside(string $names, string $note): void
    {
        preg_match_all('/"([^"]+)"/', $names, $quoted);
        $this->last->value = $this->pipelines->run(MarkHandledOutside::class, new HandledOutsideMarking(
            array_map($this->last->bill(...), $quoted[1]),
            $note,
        ));
    }

    #[When('the owner unmarks :bill')]
    public function unmarks(string $bill): void
    {
        $this->last->value = $this->pipelines->run(UnmarkHandledOutside::class, new ById($this->last->bill($bill)));
        Assert::isInstanceOf($this->last->value, BillView::class);
    }

    #[When('the owner lists the bills in no statement')]
    public function listsAllTheBillsInNoStatement(): void
    {
        $this->last->value = $this->pipelines->run(ListBills::class, new BillsQuery(100, 0, inStatement: false));
    }

    #[When('the owner lists the bills of :property in no statement')]
    public function listsTheBillsInNoStatement(string $property): void
    {
        $this->last->value = $this->pipelines->run(
            ListBills::class,
            new BillsQuery(100, 0, propertyId: $this->last->property($property), inStatement: false),
        );
    }

    #[Then('/^"([^"]+)" is a (\w+) (\w+) bill of "([^"]+)"$/')]
    public function isABillOf(string $bill, string $state, string $type, string $property): void
    {
        $view = $this->view($bill);
        Assert::same($view->bill->state->value, $state, "$bill is {$view->bill->state->value}: {$view->bill->reason}");
        Assert::same($view->bill->fields->type?->value, $type);
        Assert::same($view->propertyName, $property);
    }

    #[Then('/^"([^"]+)" is a (\w+) (\w+) bill kept personal$/')]
    public function isAPersonalBill(string $bill, string $state, string $type): void
    {
        $view = $this->view($bill);
        Assert::same($view->bill->state->value, $state, "$bill is {$view->bill->state->value}: {$view->bill->reason}");
        Assert::same($view->bill->fields->type?->value, $type);
        Assert::true($view->bill->personal, "$bill is not kept personal");
        Assert::null($view->bill->propertyId);
    }

    #[Then('/^"([^"]+)" is (UNASSIGNED|UNREADABLE|PARSED)$/')]
    public function is(string $bill, string $state): void
    {
        Assert::same($this->view($bill)->bill->state->value, $state);
    }

    #[Then('/^"([^"]+)" is (UNASSIGNED|UNREADABLE|PARSED) because "([^"]+)"$/')]
    public function isBecause(string $bill, string $state, string $reason): void
    {
        $view = $this->view($bill);
        Assert::same($view->bill->state->value, $state);
        Assert::same($view->bill->reason, $reason);
    }

    #[Then('/^"([^"]+)" is a (REGULAR|PARTIAL|SETTLEMENT)$/')]
    public function isAKind(string $bill, string $kind): void
    {
        Assert::same($this->view($bill)->bill->fields->kind?->value, $kind);
    }

    #[Then('/^"([^"]+)" was used from (\S+) to (\S+), totals (\d+) and is (\d+) to pay$/')]
    public function wasUsed(string $bill, string $from, string $to, string $total, string $toPay): void
    {
        $fields = $this->view($bill)->bill->fields;
        Assert::same($fields->period?->from->asString(), $from);
        Assert::same($fields->period->to->asString(), $to);
        Assert::same($fields->total, (int) $total);
        Assert::same($fields->amountToPay, (int) $toPay);
    }

    #[Then(':bill has its period corrected by hand')]
    public function hasItsPeriodCorrected(string $bill): void
    {
        Assert::inArray('period', $this->view($bill)->bill->corrected);
    }

    #[Then('its document is in the folder of :property')]
    public function itsDocumentIsInTheFolderOf(string $property): void
    {
        $this->documentIsIn('bills/' . $this->last->property($property) . '/');
    }

    #[Then('its document is in the folder of personal bills')]
    public function itsDocumentIsWithThePersonal(): void
    {
        $this->documentIsIn(BillFiles::PERSONAL . '/');
    }

    #[Then('its document is in the folder of unknown bills')]
    public function itsDocumentIsWithTheUnknown(): void
    {
        $this->documentIsIn(BillFiles::UNKNOWN . '/');
    }

    #[Then('the document of :bill is deleted')]
    public function theDocumentIsDeleted(string $bill): void
    {
        Assert::null($this->files->pathOf($this->last->files[$bill] ?? ''));
    }

    #[Then('the owner is notified that :bill needs its property')]
    public function notifiedUnassigned(string $bill): void
    {
        $this->notified('bill-unassigned:' . $this->last->bill($bill));
    }

    #[Then('the owner is notified that :bill could not be read')]
    public function notifiedUnreadable(string $bill): void
    {
        $this->notified('bill-unreadable:' . $this->last->bill($bill));
    }

    #[Then('/^there (?:is|are) (\d+) bills?$/')]
    public function thereAreBills(string $count): void
    {
        Assert::count($this->bills->all(), (int) $count);
    }

    #[Then('the drop folder is empty')]
    public function theDropFolderIsEmpty(): void
    {
        Assert::same($this->files->waiting(), []);
    }

    #[Then('/^the bills listed are (.+)$/')]
    public function theBillsListedAre(string $names): void
    {
        preg_match_all('/"([^"]+)"/', $names, $quoted);
        $list = $this->last->value;
        Assert::isInstanceOf($list, BillList::class);
        Assert::same(
            array_map(static fn (BillView $v): ?string => $v->bill->label, $list->bills),
            $quoted[1],
        );
    }

    /** @return array<string, string> a table of names and values */
    private static function rows(TableNode $table): array
    {
        $rows = [];
        foreach ($table->getRows() as $row) {
            $rows[$row[0]] = $row[1] ?? '';
        }

        return $rows;
    }

    /** @return non-empty-string a UUID made from a name, the same each time */
    private static function uuid(string $name): string
    {
        $hex = md5($name);

        return sprintf(
            '%s-%s-7%s-8%s-%s',
            substr($hex, 0, 8),
            substr($hex, 8, 4),
            substr($hex, 12, 3),
            substr($hex, 15, 3),
            substr($hex, 18, 12),
        );
    }

    private function drop(string $name, string $text): void
    {
        $this->last->files[$name] = $this->files->drop($name, $text)->id;
        $this->last->billName = $name;
    }

    /** The drop folder imported, as files' event or the hourly run does; each file's bill named after it. */
    private function import(): void
    {
        $this->last->value = $this->pipelines->run(ImportBills::class, new ImportRun());
        Assert::isInstanceOf($this->last->value, Imported::class);
        foreach ($this->bills->all() as $bill) {
            $name = array_search($bill->document?->fileId, $this->last->files, true);
            if (is_string($name)) {
                $this->last->bills[$name] = $bill->id;
            }
        }
    }

    private function view(string $bill): BillView
    {
        $view = $this->pipelines->run(ShowBill::class, new ById($this->last->bill($bill)));
        Assert::isInstanceOf($view, BillView::class);
        $this->last->billName = $bill;

        return $view;
    }

    private function documentIsIn(string $folder): void
    {
        $document = $this->view($this->last->billName ?? '')->bill->document;
        Assert::notNull($document);
        Assert::startsWith($document->path, $folder);
        Assert::same($this->files->pathOf($document->fileId), $document->path);
    }

    private function notified(string $dedupeKey): void
    {
        $keys = array_map(static fn ($n): string => $n->dedupeKey, $this->events->notifications);
        Assert::inArray($dedupeKey, $keys);
    }
}
