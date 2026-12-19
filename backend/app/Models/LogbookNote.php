<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Index row for one Markdown file in a project's vault.
 * The file on disk is the source of truth; `content` is kept for full-text search.
 */
#[Fillable(['project_id', 'path', 'title', 'title_key', 'path_key', 'content', 'content_hash', 'size_bytes'])]
#[Hidden(['content'])]
class LogbookNote extends Model
{
    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * Outgoing [[wiki links]] of this note.
     *
     * @return HasMany<LogbookLink, $this>
     */
    public function links(): HasMany
    {
        return $this->hasMany(LogbookLink::class, 'note_id');
    }

    /**
     * @return HasMany<LogbookTag, $this>
     */
    public function tags(): HasMany
    {
        return $this->hasMany(LogbookTag::class, 'note_id');
    }
}
