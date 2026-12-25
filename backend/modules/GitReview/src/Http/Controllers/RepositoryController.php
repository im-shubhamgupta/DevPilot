<?php

declare(strict_types=1);

namespace Modules\GitReview\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Modules\GitReview\Exceptions\GitReviewException;
use Modules\GitReview\Http\Requests\StoreRepositoryRequest;
use Modules\GitReview\Http\Resources\RepositoryResource;
use Modules\GitReview\Models\Repository;
use Modules\GitReview\Services\Git\BranchLister;
use Modules\GitReview\Services\Git\RepoPath;

class RepositoryController extends Controller
{
    /**
     * All registered repositories, sorted by name.
     */
    public function index(): AnonymousResourceCollection
    {
        return RepositoryResource::collection(Repository::query()->orderBy('name')->get());
    }

    /**
     * Folders under the repos root that are Git repositories and not added yet.
     * `meta.root_available` is false when the repos folder is not mounted.
     */
    public function available(RepoPath $paths): JsonResponse
    {
        $added = Repository::query()->pluck('path')->all();

        return response()->json([
            'data' => array_values(array_diff($paths->discover(), $added)),
            'meta' => ['root_available' => $paths->rootAvailable()],
        ]);
    }

    /**
     * Register a repository by its folder under the repos root.
     *
     * @throws GitReviewException INVALID_REPO_PATH, NOT_A_GIT_REPO, or REPO_EXISTS (409).
     */
    public function store(StoreRepositoryRequest $request, RepoPath $paths): JsonResponse
    {
        $path = $request->string('path')->toString();
        $paths->resolve($path);

        if (Repository::query()->where('path', $path)->exists()) {
            throw GitReviewException::alreadyAdded($path);
        }

        $repository = Repository::query()->create([
            'name' => $request->filled('name') ? $request->string('name')->toString() : basename($path),
            'path' => $path,
            'default_base_branch' => $request->input('default_base_branch'),
            'created_by' => $request->user()?->getAuthIdentifier(),
        ]);

        return (new RepositoryResource($repository))->response()->setStatusCode(201);
    }

    /**
     * Remove a repository from the list. The folder and its code are not touched.
     */
    public function destroy(Repository $repository): Response
    {
        $repository->delete();

        return response()->noContent();
    }

    /**
     * Local and remote-tracking branches with their last commit, newest first.
     *
     * @throws GitReviewException when the folder is gone or Git fails.
     */
    public function branches(Repository $repository, RepoPath $paths, BranchLister $lister): JsonResponse
    {
        return response()->json(['data' => $lister->list($paths->resolve($repository->path))]);
    }
}
