<?php

declare(strict_types=1);

namespace App\Actions\Logbook;

use App\Exceptions\LogbookException;
use App\Models\Project;
use App\Services\Logbook\NoteIndexer;
use App\Services\Logbook\Vault;
use App\Services\Logbook\VaultPath;
use Illuminate\Support\Facades\DB;

class MoveFolder
{
    public function __construct(private readonly NoteIndexer $indexer) {}

    /**
     * Rename or move a folder with all notes inside it. The index rows are updated in a
     * transaction and the folder is moved last, so a failed move rolls the index back.
     *
     * @return string The new normalised folder path.
     *
     * @throws LogbookException INVALID_PATH, NOT_FOUND or PATH_EXISTS.
     */
    public function handle(Project $project, string $from, string $to): string
    {
        $from = VaultPath::normalize($from);
        $to = VaultPath::normalize($to);
        $vault = new Vault($project);

        if (! $vault->directoryExists($from)) {
            throw LogbookException::notFound("Folder \"{$from}\"");
        }

        if ($from === $to) {
            return $to;
        }

        if (VaultPath::isInside($to, $from)) {
            throw LogbookException::invalidPath('A folder cannot be moved into itself.');
        }

        if ($vault->exists($to)) {
            throw LogbookException::pathExists($to);
        }

        DB::transaction(function () use ($project, $vault, $from, $to): void {
            $notes = $project->logbookNotes()
                ->where('path', 'like', addcslashes($from, '%_\\').'/%')
                ->get();

            foreach ($notes as $note) {
                $this->indexer->rename($note, $to.substr($note->path, strlen($from)));
            }

            $vault->moveDirectory($from, $to);
        });

        return $to;
    }
}
