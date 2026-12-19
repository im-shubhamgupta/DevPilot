<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Projects\StoreProjectRequest;
use App\Http\Resources\V1\ProjectResource;
use App\Models\Project;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

class ProjectController extends Controller
{
    /**
     * Projects the current user belongs to, sorted by name.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        return ProjectResource::collection($request->user()->projects()->orderBy('name')->get());
    }

    /**
     * Create a project; the creator becomes its first member.
     */
    public function store(StoreProjectRequest $request): ProjectResource
    {
        $project = DB::transaction(function () use ($request): Project {
            $project = Project::query()->create($request->validated() + ['created_by' => $request->user()->id]);
            $project->members()->attach($request->user()->id);

            return $project;
        });

        return new ProjectResource($project);
    }
}
