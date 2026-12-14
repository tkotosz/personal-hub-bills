<?php

declare(strict_types=1);

namespace App\Application\ShareStatement;

use App\Application\Shared\ById;
use App\Application\ShareStatement\Component\ShareIt;
use App\Application\Views\StatementView;
use App\Domain\NotAllowed;
use App\Domain\NotFound;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: a statement's documents in a ZIP with a share link. */
final readonly class ShareStatement
{
    /** @return Pipeline<ById, StatementView, NotFound|NotAllowed|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ById::class, 'Share statement')
            ->pipe(ShareIt::class);
    }
}
