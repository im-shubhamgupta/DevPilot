<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Logbook;

use App\Actions\Logbook\SearchNotes;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Logbook\SearchRequest;
use App\Models\Project;
use Illuminate\Http\JsonResponse;

class SearchController extends Controller
{
    public function __invoke(SearchRequest $request, Project $project, SearchNotes $action): JsonResponse
    {
        return response()->json(['data' => $action->handle(
            $project,
            (string) $request->validated('q'),
            $request->validated('tag'),
        )]);
    }
}
