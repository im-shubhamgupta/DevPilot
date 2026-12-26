<?php

declare(strict_types=1);

namespace Modules\GitReview\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Modules\GitReview\Exceptions\GitReviewException;
use Modules\GitReview\Http\Requests\LogRequest;
use Modules\GitReview\Models\Repository;
use Modules\GitReview\Services\Git\RepoPath;
use Modules\GitReview\Services\Logs\GitLogReader;

class LogController extends Controller
{
    private const MAX_ENTRIES = 1000;

    /**
     * Git audit log of one day, newest first (developer tracking).
     * Query: date=Y-m-d (default: today in the app time zone), repository=<id> (optional filter).
     * Returns 404 when the log viewer is switched off (`git-review.log.viewer`).
     *
     * @throws GitReviewException INVALID_REPO_PATH when the filtered repository's folder is gone.
     */
    public function index(LogRequest $request, GitLogReader $logs, RepoPath $paths): JsonResponse
    {
        abort_unless((bool) config('git-review.log.viewer'), 404);

        $valid = $request->validated();

        $date = $valid['date'] ?? now()->format('Y-m-d');
        $repo = isset($valid['repository'])
            ? $paths->resolve(Repository::query()->findOrFail($valid['repository'])->path)
            : null;

        $result = $logs->read($date, $repo, self::MAX_ENTRIES);

        return response()->json([
            'data' => $result['entries'],
            'meta' => ['date' => $date, 'dates' => $logs->dates(), 'truncated' => $result['truncated']],
        ]);
    }
}
