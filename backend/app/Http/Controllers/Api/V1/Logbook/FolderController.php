<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Logbook;

use App\Actions\Logbook\CreateFolder;
use App\Actions\Logbook\DeleteFolder;
use App\Actions\Logbook\MoveFolder;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Logbook\FolderRequest;
use App\Http\Requests\V1\Logbook\MoveRequest;
use App\Models\Project;
use Illuminate\Http\JsonResponse;

class FolderController extends Controller
{
    public function store(FolderRequest $request, Project $project, CreateFolder $action): JsonResponse
    {
        return response()->json(['data' => ['path' => $action->handle($project, $request->validated('path'))]], 201);
    }

    public function move(MoveRequest $request, Project $project, MoveFolder $action): JsonResponse
    {
        $request->validate(['from' => ['required']]);

        return response()->json(['data' => [
            'path' => $action->handle($project, $request->validated('from'), $request->validated('path')),
        ]]);
    }

    public function destroy(FolderRequest $request, Project $project, DeleteFolder $action): JsonResponse
    {
        return response()->json(['data' => ['deleted_notes' => $action->handle($project, $request->validated('path'))]]);
    }
}
