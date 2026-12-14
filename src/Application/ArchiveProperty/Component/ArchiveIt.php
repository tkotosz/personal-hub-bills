<?php

declare(strict_types=1);

namespace App\Application\ArchiveProperty\Component;

use App\Application\Shared\ById;
use App\Application\Views\PropertyView;
use App\Application\Views\Views;
use App\Domain\NotFound;
use App\Domain\Properties;
use Psr\Clock\ClockInterface;

/** The property archived: it keeps its bills and statements, and gets no new bills by matching. Archived already: kept as it was. */
final readonly class ArchiveIt
{
    public function __construct(private Properties $properties, private ClockInterface $clock, private Views $views)
    {
    }

    public function __invoke(ById $ref): PropertyView|NotFound
    {
        $property = $this->properties->get($ref->id);
        if ($property === null) {
            return NotFound::property($ref->id);
        }
        $archived = $property->archived($this->clock->now());
        $this->properties->save($archived);

        return $this->views->property($archived);
    }
}
