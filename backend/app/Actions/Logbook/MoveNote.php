<?php

declare(strict_types=1);

namespace App\Actions\Logbook;

use App\Exceptions\LogbookException;
use App\Models\LogbookNote;
use App\Services\Logbook\NoteIndexer;
use App\Services\Logbook\Vault;
use App\Services\Logbook\VaultPath;

class MoveNote
{
    public function __construct(private readonly NoteIndexer $indexer) {}

    /**
     * Rename or move a note. Links in other notes are not rewritten in Phase 1;
     * they resolve by name, so a rename changes what [[Old name]] points to.
     *
     * @throws LogbookException INVALID_PATH or PATH_EXISTS.
     */
    public function handle(LogbookNote $note, string $newPath): LogbookNote
    {
        $newPath = VaultPath::note($newPath);

        if ($newPath === $note->path) {
            return $note;
        }

        $vault = new Vault($note->project);
        $caseOnly = mb_strtolower($newPath) === mb_strtolower($note->path);

        if (! $caseOnly && ($vault->exists($newPath)
            || $note->project->logbookNotes()->where('path', $newPath)->exists())) {
            throw LogbookException::pathExists($newPath);
        }

        $vault->move($note->path, $newPath);
        $this->indexer->rename($note, $newPath);

        return $note;
    }
}
