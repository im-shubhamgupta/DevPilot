<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Models\LogbookNote;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A note's metadata, plus `content` when the controller passes it in.
 *
 * @mixin LogbookNote
 */
class NoteResource extends JsonResource
{
    private ?string $content = null;

    public function withContent(string $content): static
    {
        $this->content = $content;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'path' => $this->path,
            'title' => $this->title,
            'hash' => $this->content_hash,
            'size_bytes' => $this->size_bytes,
            'updated_at' => $this->updated_at,
            'content' => $this->when($this->content !== null, fn () => $this->content),
        ];
    }
}
