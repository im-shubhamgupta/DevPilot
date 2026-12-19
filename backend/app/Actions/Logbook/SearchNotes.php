<?php

declare(strict_types=1);

namespace App\Actions\Logbook;

use App\Models\LogbookNote;
use App\Models\Project;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class SearchNotes
{
    private const SNIPPET_RADIUS = 80;

    /**
     * Full-text search over note titles and content, optionally filtered by tag.
     * Uses the MariaDB FULLTEXT index (prefix matching, every word required);
     * other databases and words shorter than 3 characters fall back to LIKE.
     *
     * @param  string  $query  Free text; may be empty when $tag is given.
     * @param  string|null  $tag  Tag without "#", case-insensitive.
     * @return Collection<int, array{id: int, path: string, title: string, snippet: string, updated_at: mixed}>
     */
    public function handle(Project $project, string $query, ?string $tag = null): Collection
    {
        $words = $this->words($query);
        $limit = (int) config('logbook.max_results');

        $builder = $project->logbookNotes()
            ->select(['id', 'path', 'title', 'updated_at', DB::raw('SUBSTR(content, 1, 20000) AS excerpt')]);

        if ($tag !== null && $tag !== '') {
            $builder->whereIn('id', fn ($q) => $q->select('note_id')->from('logbook_tags')
                ->where('project_id', $project->getKey())
                ->where('tag', mb_strtolower(ltrim($tag, '#'))));
        }

        if ($words !== []) {
            $this->applyText($builder, $words);
        } else {
            $builder->orderBy('title');
        }

        return $builder->limit($limit)->get()->map(fn (LogbookNote $note) => [
            'id' => $note->id,
            'path' => $note->path,
            'title' => $note->title,
            'snippet' => $this->snippet((string) $note->getAttribute('excerpt'), $words),
            'updated_at' => $note->updated_at,
        ]);
    }

    /**
     * @return list<string>
     */
    private function words(string $query): array
    {
        // Drop FULLTEXT boolean operators so user input can never change the query meaning.
        $clean = preg_replace('/[+\-<>()~*"@]+/u', ' ', $query) ?? '';

        return array_values(array_slice(array_filter(preg_split('/\s+/u', trim($clean)) ?: []), 0, 10));
    }

    /**
     * @param  Builder<LogbookNote>|HasMany<LogbookNote, Project>  $builder
     * @param  list<string>  $words
     */
    private function applyText($builder, array $words): void
    {
        $fullText = in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)
            && min(array_map('mb_strlen', $words)) >= 3;

        if ($fullText) {
            $boolean = implode(' ', array_map(fn (string $w) => '+'.$w.'*', $words));
            $builder->whereFullText(['title', 'content'], $boolean, ['mode' => 'boolean'])
                ->orderByRaw('MATCH(title, content) AGAINST (? IN BOOLEAN MODE) DESC', [$boolean]);

            return;
        }

        foreach ($words as $word) {
            $like = '%'.addcslashes($word, '%_\\').'%';
            $builder->where(fn ($q) => $q->where('title', 'like', $like)->orWhere('content', 'like', $like));
        }

        $builder->orderBy('title');
    }

    /**
     * Short plain-text excerpt around the first matching word.
     *
     * @param  list<string>  $words
     */
    private function snippet(string $text, array $words): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');
        $position = 0;

        foreach ($words as $word) {
            $found = mb_stripos($text, $word);

            if ($found !== false) {
                $position = $found;
                break;
            }
        }

        $start = max(0, $position - self::SNIPPET_RADIUS);
        $snippet = mb_substr($text, $start, self::SNIPPET_RADIUS * 2);

        return ($start > 0 ? '…' : '').$snippet.(mb_strlen($text) > $start + self::SNIPPET_RADIUS * 2 ? '…' : '');
    }
}
