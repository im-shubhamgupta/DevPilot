<?php

declare(strict_types=1);

namespace App\Actions\Logbook;

use App\Exceptions\LogbookException;
use App\Models\LogbookNote;
use App\Services\Logbook\NoteIndexer;
use App\Services\Logbook\Vault;

class UpdateNote
{
    public function __construct(private readonly NoteIndexer $indexer) {}

    /**
     * Save new content. When $baseHash is given and the file on disk no longer matches it,
     * the save is refused so that changes made elsewhere are never silently overwritten.
     *
     * @param  string|null  $baseHash  Hash of the content the editor started from; null forces the write.
     *
     * @throws LogbookException NOTE_CONFLICT (with current_hash) or NOTE_TOO_LARGE.
     */
    public function handle(LogbookNote $note, string $content, ?string $baseHash): LogbookNote
    {
        EnsureNoteSize::check($content);

        $vault = new Vault($note->project);
        $current = $vault->read($note->path);

        if ($baseHash !== null && $current !== null && NoteIndexer::hash($current) !== $baseHash) {
            throw LogbookException::conflict(NoteIndexer::hash($current));
        }

        if ($current !== $content) {
            $vault->write($note->path, $content);
        }

        return $this->indexer->index($note->project, $note->path, $content);
    }
}
