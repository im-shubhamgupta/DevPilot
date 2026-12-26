<?php

declare(strict_types=1);

namespace Modules\GitReview\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Modules\GitReview\Exceptions\GitReviewException;
use Modules\GitReview\Http\Requests\TrackCodeRequest;
use Modules\GitReview\Http\Requests\TrackFilesRequest;
use Modules\GitReview\Http\Requests\TrackRequest;
use Modules\GitReview\Models\Repository;
use Modules\GitReview\Services\Git\RepoPath;
use Modules\GitReview\Services\Tracking\TrackingService;

/**
 * Tracking tab: search commits by person, file, code text or message; find who wrote a piece of code.
 * Read-only; nothing is saved.
 */
class TrackingController extends Controller
{
    /**
     * Commits matching the filters, with a summary by author and by file.
     *
     * @throws GitReviewException INVALID_REPO_PATH, REF_NOT_FOUND, GIT_TIMEOUT, Git errors.
     */
    public function commits(TrackRequest $request, Repository $repository, RepoPath $paths, TrackingService $tracking): JsonResponse
    {
        return response()->json(['data' => $tracking->commits($paths->resolve($repository->path), $request->trackInput())]);
    }

    /**
     * People with commits in the period (author picker).
     *
     * @throws GitReviewException INVALID_REPO_PATH, REF_NOT_FOUND, Git errors.
     */
    public function authors(TrackRequest $request, Repository $repository, RepoPath $paths, TrackingService $tracking): JsonResponse
    {
        $q = $request->trackInput();

        return response()->json(['data' => $tracking->authors($paths->resolve($repository->path), $q['ref'], $q['since'], $q['until'])]);
    }

    /**
     * Files and folders on a branch (file picker). Query: ref (required).
     *
     * @throws GitReviewException INVALID_REPO_PATH, REF_NOT_FOUND, Git errors.
     */
    public function files(TrackFilesRequest $request, Repository $repository, RepoPath $paths, TrackingService $tracking): JsonResponse
    {
        return response()->json(['data' => $tracking->files($paths->resolve($repository->path), (string) $request->input('ref'))]);
    }

    /**
     * Who wrote a pasted piece of code, and the history of those lines.
     *
     * @throws GitReviewException INVALID_REPO_PATH, REF_NOT_FOUND, GIT_TIMEOUT, Git errors.
     */
    public function code(TrackCodeRequest $request, Repository $repository, RepoPath $paths, TrackingService $tracking): JsonResponse
    {
        return response()->json(['data' => $tracking->code($paths->resolve($repository->path), $request->codeInput())]);
    }
}
