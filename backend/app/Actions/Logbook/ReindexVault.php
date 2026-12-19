<?php

declare(strict_types=1);

namespace App\Actions\Logbook;

use App\Exceptions\LogbookException;
use App\Models\Project;
use App\Services\Logbook\NoteIndexer;
use App\Services\Logbook\Vault;
use App\Services\Logbook\VaultPath;

class ReindexVault
{
    public function __construct(private readonly NoteIndexer $indexer) {}

    /**
     * Bring the index in line with the files on disk: index new or changed files and remove
     * rows whose file is gone. Unchanged files are skipped (compared by SHA-256), so this is
     * cheap to run repeatedly. Files with names the vault does not allow are skipped.
     *
     * @return array{indexed: int, unchanged: int, removed: int, skipped: int}
     */
    public function handle(Project $project): array
    {
        $vault = new Vault($project);
        $known = $project->logbookNotes()->pluck('content_hash', 'path')->all();
        $stats = ['indexed' => 0, 'unchanged' => 0, 'removed' => 0, 'skipped' => 0];
        $seen = [];

        foreach ($vault->notes() as $path) {
            try {
                $normalized = VaultPath::note($path);
            } catch (LogbookException) {
                $stats['skipped']++;

                continue;
            }

            if ($normalized !== $path) {
                $stats['skipped']++;

                continue;
            }

            $seen[$path] = true;
            $content = (string) $vault->read($path);

            if (($known[$path] ?? null) === NoteIndexer::hash($content)) {
                $stats['unchanged']++;

                continue;
            }

            $this->indexer->index($project, $path, $content);
            $stats['indexed']++;
        }

        $missing = array_keys(array_diff_key($known, $seen));

        foreach (array_chunk($missing, 500) as $chunk) {
            $stats['removed'] += $project->logbookNotes()->whereIn('path', $chunk)->delete();
        }

        return $stats;
    }
}
