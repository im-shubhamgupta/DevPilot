<?php

declare(strict_types=1);

namespace Modules\GitReview;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\GitReview\Services\Compare\CompareService;
use Modules\GitReview\Services\Git\CommitResolver;
use Modules\GitReview\Services\Git\GitRunner;
use Modules\GitReview\Services\Git\HistoryReader;
use Modules\GitReview\Services\Git\RepoPath;
use Modules\GitReview\Services\Logs\GitLogReader;
use Modules\GitReview\Services\Tracking\TrackingService;

/**
 * Registers the Git Review module: config, routes (/api/git-review/v1), migrations and services.
 * The module does not depend on any DevPilot class (D-017).
 */
class GitReviewServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/git-review.php', 'git-review');

        // Own log channel for the Git audit log, unless the host app already defines one.
        if (config('logging.channels.git-review') === null) {
            config(['logging.channels.git-review' => [
                'driver' => 'daily',
                'path' => storage_path('logs/git-review.log'),
                'level' => config('git-review.log.level'),
                'days' => config('git-review.log.days'),
                'replace_placeholders' => true,
            ]]);
        }

        $this->app->singleton(GitRunner::class, fn () => new GitRunner(
            binary: (string) config('git-review.git_binary'),
            timeoutSeconds: (int) config('git-review.timeout'),
            maxOutputBytes: (int) config('git-review.max_output_bytes'),
            logger: Log::channel('git-review'),
        ));

        $this->app->singleton(RepoPath::class, fn () => new RepoPath((string) config('git-review.repos_root')));

        $this->app->singleton(CommitResolver::class, fn ($app) => new CommitResolver(
            $app->make(GitRunner::class),
            (string) config('git-review.timezone'),
        ));

        $this->app->singleton(GitLogReader::class, fn () => new GitLogReader(
            dirname((string) config('logging.channels.git-review.path')),
            (string) config('app.timezone'),
        ));

        $this->app->singleton(CompareService::class, fn ($app) => new CompareService(
            $app->make(CommitResolver::class),
            $app->make(HistoryReader::class),
            (int) config('git-review.max_commits'),
        ));

        $this->app->singleton(TrackingService::class, fn ($app) => new TrackingService(
            $app->make(GitRunner::class),
            $app->make(CommitResolver::class),
            (int) config('git-review.max_commits'),
        ));
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');

        RateLimiter::for('git-review', fn (Request $request) => Limit::perMinute(300)
            ->by($request->user()?->getAuthIdentifier() ?: $request->ip()));

        Route::prefix('api/git-review/v1')
            ->middleware(['api', 'auth:sanctum', 'throttle:git-review'])
            ->group(__DIR__.'/../routes/api.php');
    }
}
