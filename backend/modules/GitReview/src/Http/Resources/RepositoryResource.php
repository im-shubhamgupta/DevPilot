<?php

declare(strict_types=1);

namespace Modules\GitReview\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\GitReview\Models\Repository;

/**
 * @mixin Repository
 */
class RepositoryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'path' => $this->path,
            'default_base_branch' => $this->default_base_branch,
            'created_at' => $this->created_at,
        ];
    }
}
