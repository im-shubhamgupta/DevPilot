<?php

declare(strict_types=1);

namespace App\Actions\Logbook;

use App\Exceptions\LogbookException;
use App\Models\Project;
use App\Services\Logbook\Vault;
use App\Services\Logbook\VaultPath;
use Illuminate\Support\Facades\DB;

class DeleteFolder
{
    /**
     * Delete a folder and every note inside it. Index rows are removed in a transaction
     * and the folder is deleted last, so a failed delete rolls the index back.
     *
     * @return int Number of notes deleted.
     *
     * @throws LogbookException INVALID_PATH or NOT_FOUND.
     */
    public function handle(Project $project, string $path): int
    {
        $path = VaultPath::normalize($path);
        $vault = new Vault($project);

        if (! $vault->directoryExists($path)) {
            throw LogbookException::notFound("Folder \"{$path}\"");
        }

        return DB::transaction(function () use ($project, $vault, $path): int {
            $deleted = $project->logbookNotes()
                ->where('path', 'like', addcslashes($path, '%_\\').'/%')
                ->delete();

            $vault->deleteDirectory($path);

            return $deleted;
        });
    }
}
