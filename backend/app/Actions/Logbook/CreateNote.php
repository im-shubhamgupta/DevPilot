<?php

declare(strict_types=1);

namespace App\Actions\Logbook;

use App\Exceptions\LogbookException;
use App\Models\LogbookNote;
use App\Models\Project;
use App\Services\Logbook\NoteIndexer;
use App\Services\Logbook\Vault;
use App\Services\Logbook\VaultPath;

class CreateNote
{
    public function __construct(private readonly NoteIndexer $indexer) {}

    /**
     * Create a new Markdown note (".md" is added when missing). Parent folders are created.
     *
     * @throws LogbookException INVALID_PATH, PATH_EXISTS or NOTE_TOO_LARGE.
     */
    public function handle(Project $project, string $path, string $content = ''): LogbookNote
    {
        $path = VaultPath::note($path);
        EnsureNoteSize::check($content);

        $vault = new Vault($project);

        if ($vault->exists($path) || $project->logbookNotes()->where('path', $path)->exists()) {
            throw LogbookException::pathExists($path);
        }

        // File first, then index: if indexing fails, `logbook:reindex` recovers from the file.
        $vault->write($path, $content);

        return $this->indexer->index($project, $path, $content);
    }
}
