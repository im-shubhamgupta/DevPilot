<?php

declare(strict_types=1);

namespace App\Actions\Logbook;

use App\Exceptions\LogbookException;
use App\Models\LogbookNote;
use App\Services\Logbook\NoteIndexer;
use App\Services\Logbook\Vault;

class ReadNote
{
    public function __construct(private readonly NoteIndexer $indexer) {}

    /**
     * Read a note from disk. If the file was edited outside DevPilot, the index is refreshed;
     * if the file was deleted outside DevPilot, the index row is removed.
     *
     * @return array{note: LogbookNote, content: string}
     *
     * @throws LogbookException NOT_FOUND when the file no longer exists.
     */
    public function handle(LogbookNote $note): array
    {
        $content = (new Vault($note->project))->read($note->path);

        if ($content === null) {
            $note->delete();

            throw LogbookException::notFound('This note');
        }

        if (NoteIndexer::hash($content) !== $note->content_hash) {
            $note = $this->indexer->index($note->project, $note->path, $content);
        }

        return ['note' => $note, 'content' => $content];
    }
}
