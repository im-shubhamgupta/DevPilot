<?php

declare(strict_types=1);

namespace Modules\GitReview\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Modules\GitReview\Exceptions\GitReviewException;
use Modules\GitReview\Http\Requests\CompareRequest;
use Modules\GitReview\Http\Requests\DiffRequest;
use Modules\GitReview\Models\Repository;
use Modules\GitReview\Services\Compare\CompareService;
use Modules\GitReview\Services\Git\CommitResolver;
use Modules\GitReview\Services\Git\HistoryReader;
use Modules\GitReview\Services\Git\RepoPath;

class CompareController extends Controller
{
    /**
     * Compare branches by date (snapshot or range), own or all changes. Nothing is saved.
     *
     * @throws GitReviewException INVALID_REPO_PATH, REF_NOT_FOUND, NO_COMMIT_AT_DATE, NO_COMMON_HISTORY, Git errors.
     */
    public function compare(CompareRequest $request, Repository $repository, RepoPath $paths, CompareService $compare): JsonResponse
    {
        return response()->json(['data' => $compare->compare($paths->resolve($repository->path), $request->compareInput())]);
    }

    /**
     * Diff of one file between two commits, parsed into hunks for the side-by-side view.
     * `from` may be the empty tree (file view of a branch's first commit).
     *
     * @throws GitReviewException INVALID_REPO_PATH, COMMIT_NOT_FOUND, Git errors.
     */
    public function diff(DiffRequest $request, Repository $repository, RepoPath $paths, CommitResolver $commits, HistoryReader $history): JsonResponse
    {
        $repoPath = $paths->resolve($repository->path);
        $from = $request->string('from')->toString();
        $to = $request->string('to')->toString();
        $path = $request->string('path')->toString();

        $commits->assertCommit($repoPath, $from);
        $commits->assertCommit($repoPath, $to);

        $diff = $history->fileDiff($repoPath, $from, $to, $path, (int) config('git-review.max_diff_lines'));

        return response()->json(['data' => ['path' => $path, 'from' => $from, 'to' => $to, ...$diff]]);
    }
}
