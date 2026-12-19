<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Logbook;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Services\Logbook\Vault;
use Illuminate\Http\JsonResponse;

class TreeController extends Controller
{
    /**
     * Whole vault as flat lists (folders from disk, notes from the index).
     * The frontend builds the tree and filters titles for the quick switcher locally.
     */
    public function __invoke(Project $project): JsonResponse
    {
        $notes = $project->logbookNotes()
            ->orderBy('path')
            ->get(['id', 'path', 'title', 'updated_at']);

        return response()->json(['data' => [
            'folders' => (new Vault($project))->folders(),
            'notes' => $notes,
        ]]);
    }
}
