<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Logbook;

use App\Http\Controllers\Controller;
use App\Models\LogbookTag;
use App\Models\Project;
use Illuminate\Http\JsonResponse;

class TagController extends Controller
{
    /**
     * All tags in the vault with the number of notes using each, sorted by name.
     */
    public function __invoke(Project $project): JsonResponse
    {
        $tags = LogbookTag::query()
            ->where('project_id', $project->getKey())
            ->selectRaw('tag, COUNT(*) AS count')
            ->groupBy('tag')
            ->orderBy('tag')
            ->get()
            ->map(fn (LogbookTag $t) => ['tag' => $t->tag, 'count' => (int) $t->getAttribute('count')]);

        return response()->json(['data' => $tags]);
    }
}
