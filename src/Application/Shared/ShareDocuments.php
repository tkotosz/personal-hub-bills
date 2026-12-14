<?php

declare(strict_types=1);

namespace App\Application\Shared;

use App\Domain\Archives;
use App\Domain\BillFiles;
use App\Domain\Bills;
use App\Domain\NotAllowed;
use App\Domain\ShareLink;
use App\Domain\Shares;
use App\Domain\Statement;
use App\Domain\Statements;
use RuntimeException;

/**
 * A statement's documents for the tenant: a ZIP of its bills' documents put in files
 * (`bills/statements/<property id>/<month>.zip`, replacing an earlier one) and a share link to it
 * for 30 days, kept on the statement. Bills without a document (manual, recurring) have nothing to
 * put in it.
 */
final readonly class ShareDocuments
{
    private const int DAYS = 30;

    public function __construct(
        private Bills $bills,
        private Statements $statements,
        private BillFiles $files,
        private Archives $archives,
        private Shares $shares,
    ) {
    }

    /** @throws RuntimeException files or shares is down */
    public function share(Statement $statement): Statement|NotAllowed
    {
        $documents = [];
        foreach ($this->bills->some($statement->billIds()) as $bill) {
            if ($bill->document === null) {
                continue;
            }
            $name = $bill->document->name();
            $key = isset($documents[$name]) ? "$bill->id-$name" : $name;
            $documents[$key] = $this->files->bytes($bill->document->fileId);
        }
        if ($documents === []) {
            return new NotAllowed('NOTHING_TO_SHARE', 'None of the statement\'s bills has a document');
        }
        $zip = $this->files->put(
            "bills/statements/$statement->propertyId/{$statement->month->asString()}.zip",
            $this->archives->zip($documents),
            'application/zip',
        );
        $link = $this->shares->create($zip->id, self::DAYS);
        $shared = $statement->shared(new ShareLink($link['url'], $zip->id, $zip->path, $link['expiresAt']));
        $this->statements->save($shared);

        return $shared;
    }
}
