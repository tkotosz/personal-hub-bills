<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\CreateStatement\CreateStatement;
use App\Application\CreateStatement\Data\NewStatement;
use App\Application\DeleteStatement\DeleteStatement;
use App\Application\MarkStatementPaid\MarkStatementPaid;
use App\Application\MarkStatementSent\Data\Sending;
use App\Application\MarkStatementSent\Data\Sent;
use App\Application\MarkStatementSent\MarkStatementSent;
use App\Application\Shared\ById;
use App\Application\Shared\StatementBillInput;
use App\Application\Shared\StatementLineInput;
use App\Application\ShareStatement\ShareStatement;
use App\Application\ShowBill\ShowBill;
use App\Application\ShowStatement\ShowStatement;
use App\Application\UpdateStatement\Data\StatementChange;
use App\Application\UpdateStatement\UpdateStatement;
use App\Application\Views\BillView;
use App\Application\Views\StatementView;
use App\Application\VoidStatement\VoidStatement;
use App\Domain\Bills;
use App\Domain\Month;
use App\Domain\Statements;
use App\Infrastructure\InMemory\InMemoryFiles;
use App\Infrastructure\InMemory\InMemoryShares;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use RuntimeException;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;
use ZipArchive;

use function Safe\file_put_contents;
use function Safe\preg_match_all;
use function Safe\preg_replace;
use function Safe\tempnam;
use function Safe\unlink;

/** Steps about statements: drafting, changing, sending, paying, voiding and sharing them. */
final readonly class StatementsContext implements Context
{
    public function __construct(
        private Pipelines $pipelines,
        private LastResult $last,
        private Statements $statements,
        private InMemoryShares $shares,
        private InMemoryFiles $files,
        private Bills $all,
    ) {
    }

    #[Given('/^the owner drafted the statement of "([^"]+)" for (\S+) with (.+)$/')]
    #[When('/^the owner drafts the statement of "([^"]+)" for (\S+) with (.+)$/')]
    public function drafts(string $property, string $month, string $content): void
    {
        $lines = [];
        if (preg_match_all('/the line "([^"]+)" of (\d+)/', $content, $found) > 0) {
            foreach ($found[1] as $i => $label) {
                $lines[] = new StatementLineInput($label, (int) $found[2][$i]);
            }
        }
        $this->last->value = $this->pipelines->run(CreateStatement::class, new NewStatement(
            $this->last->property($property),
            $month,
            $this->bills($content),
            $lines,
            null,
        ));
        if ($this->last->value instanceof StatementView) {
            $this->last->statementId = $this->last->value->statement->id;
        }
    }

    #[When('/^the owner changes the draft to (.+)$/')]
    public function changesTheDraft(string $content): void
    {
        $this->last->value = $this->pipelines->run(
            UpdateStatement::class,
            new StatementChange($this->last->statement(), $this->bills($content), null, null),
        );
    }

    #[When('the owner deletes the draft')]
    public function deletesTheDraft(): void
    {
        $this->last->value = $this->pipelines->run(DeleteStatement::class, new ById($this->last->statement()));
        Assert::isInstanceOf($this->last->value, StatementView::class);
    }

    #[Given('/^the owner marked the statement sent with the total (\d+)$/')]
    #[When('/^the owner marks the statement sent with the total (\d+)(?: and the message "([^"]+)")?$/')]
    public function marksSent(string $total, string $message = ''): void
    {
        $this->last->value = $this->pipelines->run(
            MarkStatementSent::class,
            new Sending($this->last->statement(), (int) $total, $message === '' ? null : $message, true),
        );
    }

    #[When('/^the owner marks the statement sent with the total (\d+), without sharing it$/')]
    public function marksSentWithoutSharing(string $total): void
    {
        $this->last->value = $this->pipelines->run(
            MarkStatementSent::class,
            new Sending($this->last->statement(), (int) $total, null, false),
        );
    }

    #[When('the owner marks the statement paid')]
    public function marksPaid(): void
    {
        $this->last->value = $this->pipelines->run(MarkStatementPaid::class, new ById($this->last->statement()));
    }

    #[When('the owner voids the statement')]
    public function voids(): void
    {
        $this->last->value = $this->pipelines->run(VoidStatement::class, new ById($this->last->statement()));
    }

    #[When('the owner shares the statement again')]
    public function sharesAgain(): void
    {
        $this->last->value = $this->pipelines->run(ShareStatement::class, new ById($this->last->statement()));
    }

    #[Given('the shares service is down')]
    public function sharesIsDown(): void
    {
        $this->shares->down = true;
    }

    #[When('the shares service is back')]
    public function sharesIsBack(): void
    {
        $this->shares->down = false;
    }

    #[Then('/^the statement is (?:a )?(DRAFT|SENT|PAID|VOID) with the total (\d+)$/')]
    public function theStatementIs(string $status, string $total): void
    {
        $view = $this->view();
        Assert::same($view->statement->status->value, $status);
        Assert::same($view->totals?->total, (int) $total);
    }

    #[Then('/^its (\w+) subtotal is (\d+) and its (\w+) subtotal is (\d+)$/')]
    public function itsSubtotals(string $type, string $amount, string $other, string $otherAmount): void
    {
        $totals = $this->view()->totals;
        Assert::notNull($totals);
        Assert::same($totals->byType[$type] ?? null, (int) $amount);
        Assert::same($totals->byType[$other] ?? null, (int) $otherAmount);
    }

    #[Then('its message is :message')]
    public function itsMessageIs(string $message): void
    {
        Assert::same($this->view()->statement->message, $message);
    }

    #[Then('/^"([^"]+)" has no statement for (\S+)$/')]
    public function hasNoStatementFor(string $property, string $month): void
    {
        $month = Month::from($month);
        Assert::notNull($month);
        Assert::null($this->statements->activeFor($this->last->property($property), $month));
    }

    #[Then(':bill is in no statement')]
    public function isInNoStatement(string $bill): void
    {
        $view = $this->pipelines->run(ShowBill::class, new ById($this->last->bill($bill)));
        Assert::isInstanceOf($view, BillView::class);
        Assert::null($view->statement);
    }

    #[Then('/^the statement has a share link for (\d+) days$/')]
    public function hasAShareLink(string $days): void
    {
        $share = $this->view()->statement->share;
        Assert::notNull($share, 'The statement has no share link');
        Assert::same($this->shares->shared[$share->fileId] ?? null, (int) $days);
    }

    #[Then('the statement has no share link, because :reason')]
    public function hasNoShareLink(string $reason): void
    {
        Assert::null($this->view()->statement->share);
        $sent = $this->last->value;
        Assert::isInstanceOf($sent, Sent::class);
        Assert::contains($sent->shareProblem ?? '', $reason);
    }

    #[Then('the statement was not shared')]
    public function wasNotShared(): void
    {
        Assert::null($this->view()->statement->share);
        Assert::isEmpty($this->shares->shared);
        $sent = $this->last->value;
        Assert::isInstanceOf($sent, Sent::class);
        Assert::null($sent->shareProblem);
    }

    #[Then('/^the statement\'s ZIP holds (.+)$/')]
    public function theZipHolds(string $names): void
    {
        $share = $this->view()->statement->share;
        Assert::notNull($share);
        preg_match_all('/"([^"]+)"/', $names, $expected);
        $path = tempnam(sys_get_temp_dir(), 'zip');
        try {
            file_put_contents($path, $this->files->bytes($share->fileId));
            $zip = new ZipArchive();
            Assert::true($zip->open($path));
            $held = [];
            for ($i = 0; $i < $zip->numFiles; ++$i) {
                $held[] = (string) $zip->getNameIndex($i);
            }
            $zip->close();
        } finally {
            unlink($path);
        }
        sort($held);
        Assert::same($held, $expected[1]);
    }

    /** @return list<StatementBillInput> the bills a step names, each charging its total when it says so */
    private function bills(string $content): array
    {
        $content = preg_replace('/ and the line "[^"]+" of \d+/', '', $content);
        preg_match_all(
            '/"([^"]+)"( charging its total)?|(the recurring bill of \S+)/',
            $content,
            $found,
            PREG_SET_ORDER,
        );
        $bills = [];
        foreach ($found as $match) {
            $name = ($match[3] ?? '') !== '' ? $match[3] : ($match[1] ?? '');
            if (str_starts_with($name, 'the recurring bill of ')) {
                $this->nameRecurring(substr($name, strlen('the recurring bill of ')));
            }
            $bills[] = new StatementBillInput(
                $this->last->bill($name),
                ($match[2] ?? '') !== '' ? 'TOTAL' : null,
            );
        }

        return $bills;
    }

    /** The bill a recurring bill made for a month, named "the recurring bill of <month>". */
    private function nameRecurring(string $month): void
    {
        foreach ($this->all->all() as $bill) {
            if ($bill->recurringMonth?->asString() === $month) {
                $this->last->bills["the recurring bill of $month"] = $bill->id;
            }
        }
    }

    private function view(): StatementView
    {
        $view = $this->pipelines->run(ShowStatement::class, new ById($this->last->statement()));
        if (!$view instanceof StatementView) {
            throw new RuntimeException('No statement');
        }

        return $view;
    }
}
