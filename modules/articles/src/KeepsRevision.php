<?php

namespace Narvi\Articles;

use App\RevisionConflict;
use Illuminate\Support\Facades\DB;

/**
 * For a row that people and agents change: a change based on an old state is refused, as for a page.
 */
trait KeepsRevision
{
    /**
     * @param  int|null  $revision  the one the change is based on, null for a new row
     *
     * @throws RevisionConflict
     */
    public function saveAt(?int $revision, bool $dryRun = false): void
    {
        DB::transaction(function () use ($revision, $dryRun): void {
            if ($this->exists) {
                RevisionConflict::check(self::SUBJECT, (int) $revision, self::query()->lockForUpdate()->find($this->id, ['id', 'revision'])?->revision, self::READER);
                $this->revision = (int) $revision + ($this->isDirty() ? 1 : 0);
            }

            if (! $dryRun) {
                $this->save();
            }
        });
    }
}
