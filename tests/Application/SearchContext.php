<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\AnswerReindex\AnswerReindex;
use App\Application\AnswerReindex\Data\ReindexAsked;
use App\Application\AnswerReindex\Data\Reindexed;
use App\Domain\SearchDocument;
use App\Infrastructure\InMemory\InMemoryEvents;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use RuntimeException;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** Steps about the search documents sent to the platform's search service. */
final readonly class SearchContext implements Context
{
    public function __construct(private Pipelines $pipelines, private LastResult $last, private InMemoryEvents $events)
    {
    }

    #[When('search asks every service to send its documents again')]
    public function searchAsks(): void
    {
        $this->events->announced = [];
        $this->last->value = $this->pipelines->run(AnswerReindex::class, new ReindexAsked('reindex-1', null));
        Assert::isInstanceOf($this->last->value, Reindexed::class);
    }

    #[Then('the search document of :bill is titled :title')]
    public function isTitled(string $bill, string $title): void
    {
        Assert::same($this->document($bill)->title, $title);
    }

    #[Then('the search document of :bill names :words')]
    public function names(string $bill, string $words): void
    {
        Assert::contains($this->document($bill)->text, $words);
    }

    #[Then('the search document of :bill can be found by meaning')]
    public function theSearchDocumentCanBeFoundByMeaning(string $bill): void
    {
        Assert::true($this->document($bill)->data()['described'] ?? null);
    }

    #[Then('the search document of :bill links to its bill')]
    public function linksToItsBill(string $bill): void
    {
        Assert::same($this->document($bill)->link, '/bills/' . $this->last->bill($bill));
    }

    #[Then(':bill is no longer found by search')]
    public function isNoLongerFound(string $bill): void
    {
        $id = $this->last->bill($bill);
        Assert::keyNotExists($this->events->documents, "bill $id");
        Assert::inArray("bills.searchDocument.deleted bill $id", $this->events->announced);
    }

    #[Then('/^(\d+) documents are sent again, then the reindex is completed$/')]
    public function documentsAreSentAgain(string $count): void
    {
        $sent = array_filter(
            $this->events->announced,
            static fn (string $event): bool => str_starts_with($event, 'bills.searchDocument.updated '),
        );
        Assert::count($sent, (int) $count);
        Assert::same(end($this->events->announced), "bills.searchReindex.completed reindex-1 $count");
    }

    private function document(string $bill): SearchDocument
    {
        $id = $this->last->bill($bill);

        return $this->events->documents["bill $id"] ?? throw new RuntimeException("No search document of $bill");
    }
}
