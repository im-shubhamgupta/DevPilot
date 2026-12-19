<?php

declare(strict_types=1);

namespace App\Services\Logbook;

use App\Models\LogbookLink;
use App\Models\LogbookNote;
use App\Models\LogbookTag;
use App\Models\Project;
use Illuminate\Support\Facades\DB;

/**
 * Keeps the database index (note row, links, tags) in sync with a note's content.
 */
final class NoteIndexer
{
    public function __construct(private readonly MarkdownParser $parser) {}

    /**
     * Create or update the index for one note. Runs in a single transaction so the
     * note, its links and its tags are never half updated.
     *
     * @param  string  $path  Normalised note path (see VaultPath::note()).
     */
    public function index(Project $project, string $path, string $content): LogbookNote
    {
        $parsed = $this->parser->parse($content);

        return DB::transaction(function () use ($project, $path, $content, $parsed): LogbookNote {
            $note = LogbookNote::query()->updateOrCreate(
                ['project_id' => $project->getKey(), 'path' => $path],
                [
                    'title' => VaultPath::title($path),
                    'title_key' => VaultPath::titleKey($path),
                    'path_key' => VaultPath::pathKey($path),
                    'content' => $content,
                    'content_hash' => self::hash($content),
                    'size_bytes' => strlen($content),
                ],
            );

            $this->replaceRelations($note, $parsed['links'], $parsed['tags']);

            return $note;
        });
    }

    /**
     * Update the path-derived columns after a move or rename (content is unchanged).
     */
    public function rename(LogbookNote $note, string $newPath): void
    {
        $note->forceFill([
            'path' => $newPath,
            'title' => VaultPath::title($newPath),
            'title_key' => VaultPath::titleKey($newPath),
            'path_key' => VaultPath::pathKey($newPath),
        ])->save();
    }

    public static function hash(string $content): string
    {
        return hash('sha256', $content);
    }

    /**
     * @param  list<string>  $links
     * @param  list<string>  $tags
     */
    private function replaceRelations(LogbookNote $note, array $links, array $tags): void
    {
        LogbookLink::query()->where('note_id', $note->getKey())->delete();
        LogbookTag::query()->where('note_id', $note->getKey())->delete();

        $base = ['note_id' => $note->getKey(), 'project_id' => $note->project_id];

        if ($links !== []) {
            LogbookLink::query()->insert(array_map(fn (string $key) => $base + ['target_key' => $key], $links));
        }

        if ($tags !== []) {
            LogbookTag::query()->insert(array_map(fn (string $tag) => $base + ['tag' => $tag], $tags));
        }
    }
}
