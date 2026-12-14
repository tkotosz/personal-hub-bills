<?php

declare(strict_types=1);

namespace App\Application\ShowStatement\Component;

use App\Application\Shared\ById;
use App\Application\Views\StatementView;
use App\Application\Views\Views;
use App\Domain\NotFound;
use App\Domain\Statements;

/** A statement by its id. */
final readonly class FindStatement
{
    public function __construct(private Statements $statements, private Views $views)
    {
    }

    public function __invoke(ById $ref): StatementView|NotFound
    {
        $statement = $this->statements->get($ref->id);

        return $statement === null ? NotFound::statement($ref->id) : $this->views->statement($statement);
    }
}
