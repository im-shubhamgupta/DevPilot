<?php

declare(strict_types=1);

namespace Modules\GitReview\Tests\Support;

use Illuminate\Support\Facades\Process;
use RuntimeException;

/**
 * Builds a throwaway Git repository in a temp folder for tests.
 * Runs real Git commands, but only inside that temp folder.
 */
final class GitFixture
{
    private function __construct(public readonly string $path) {}

    /** New empty repository whose first branch is $branch. */
    public static function create(string $path, string $branch = 'dev_master'): self
    {
        mkdir($path, 0777, true);
        $repo = new self($path);
        $repo->git(['init', '--quiet', '--initial-branch='.$branch]);

        return $repo;
    }

    /**
     * Write a file and commit it with a fixed author and date.
     *
     * @param  string  $date  e.g. "2026-12-10 12:00:00 +0530" (used as author and commit date).
     */
    public function commit(string $file, string $content, string $message, string $date, string $author = 'Asha'): void
    {
        $full = $this->path.'/'.$file;
        if (! is_dir(dirname($full))) {
            mkdir(dirname($full), 0777, true);
        }
        file_put_contents($full, $content);

        $this->git(['add', '--', $file]);
        $this->git(['commit', '--quiet', '-m', $message], [
            'GIT_AUTHOR_NAME' => $author,
            'GIT_AUTHOR_EMAIL' => strtolower($author).'@example.test',
            'GIT_COMMITTER_NAME' => $author,
            'GIT_COMMITTER_EMAIL' => strtolower($author).'@example.test',
            'GIT_AUTHOR_DATE' => $date,
            'GIT_COMMITTER_DATE' => $date,
        ]);
    }

    /**
     * Merge $branch into the current branch. $fastForward true moves the branch pointer without a merge commit.
     *
     * @param  string  $date  Merge commit date, e.g. "2026-12-10 12:00:00 +0530".
     */
    public function merge(string $branch, string $message, string $date, string $author = 'Asha', bool $fastForward = false): void
    {
        $this->git(['merge', '--quiet', '--no-edit', $fastForward ? '--ff-only' : '--no-ff', '-m', $message, $branch], [
            'GIT_AUTHOR_NAME' => $author,
            'GIT_AUTHOR_EMAIL' => strtolower($author).'@example.test',
            'GIT_COMMITTER_NAME' => $author,
            'GIT_COMMITTER_EMAIL' => strtolower($author).'@example.test',
            'GIT_AUTHOR_DATE' => $date,
            'GIT_COMMITTER_DATE' => $date,
        ]);
    }

    public function branch(string $name): void
    {
        $this->git(['branch', '--', $name]);
    }

    public function checkout(string $name): void
    {
        $this->git(['checkout', '--quiet', $name]);
    }

    /**
     * @param  list<string>  $args
     * @param  array<string, string>  $env
     */
    private function git(array $args, array $env = []): void
    {
        $result = Process::path($this->path)
            ->env($env + ['GIT_CONFIG_NOSYSTEM' => '1', 'HOME' => $this->path])
            ->run(['git', '-c', 'user.name=Test', '-c', 'user.email=test@example.test', '-c', 'commit.gpgsign=false', ...$args]);

        if ($result->failed()) {
            throw new RuntimeException('Fixture git '.implode(' ', $args).' failed: '.$result->errorOutput());
        }
    }
}
