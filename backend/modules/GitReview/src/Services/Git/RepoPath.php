<?php

declare(strict_types=1);

namespace Modules\GitReview\Services\Git;

use Modules\GitReview\Exceptions\GitReviewException;

/**
 * Turns a repository path relative to the repos root into a safe absolute path.
 * Nothing outside the root is ever returned, symlinks included.
 */
class RepoPath
{
    /** Folder names: letters, digits, dot, dash, underscore; segments joined by "/". */
    private const PATTERN = '~^[A-Za-z0-9._-]+(/[A-Za-z0-9._-]+)*$~';

    public function __construct(private readonly string $root) {}

    /**
     * Absolute path of a repository inside the root.
     *
     * @param  string  $relative  e.g. "Marketplace" or "clients/shop".
     *
     * @throws GitReviewException INVALID_REPO_PATH (bad characters, "..", outside the root, missing folder)
     *                            or NOT_A_GIT_REPO (folder has no Git data).
     */
    public function resolve(string $relative): string
    {
        if (! preg_match(self::PATTERN, $relative) || in_array('..', explode('/', $relative), true)) {
            throw GitReviewException::invalidPath('Use a folder name inside the repositories folder.');
        }

        $root = $this->root();
        $real = realpath($root.'/'.$relative);

        if ($real === false || ! is_dir($real)) {
            throw GitReviewException::invalidPath("Folder \"{$relative}\" does not exist.");
        }
        if (! str_starts_with($real, $root.'/')) {
            throw GitReviewException::invalidPath('The folder must be inside the repositories folder.');
        }
        if (! self::isRepository($real)) {
            throw GitReviewException::notARepository($relative);
        }

        return $real;
    }

    /**
     * Direct sub-folders of the root that are Git repositories, sorted by name.
     *
     * @return list<string> Relative paths. Empty when the root is missing.
     */
    public function discover(): array
    {
        $root = realpath($this->root) ?: null;
        if ($root === null || ! is_dir($root)) {
            return [];
        }

        $found = [];
        foreach (scandir($root) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..' || ! preg_match(self::PATTERN, $entry)) {
                continue;
            }
            // realpath() follows symlinks, so a link pointing outside the root is skipped.
            $path = realpath($root.'/'.$entry);
            if ($path !== false && str_starts_with($path, $root.'/') && is_dir($path) && self::isRepository($path)) {
                $found[] = $entry;
            }
        }
        sort($found, SORT_NATURAL | SORT_FLAG_CASE);

        return $found;
    }

    /** Whether the repos root folder exists (it is missing when the Docker mount is not set up). */
    public function rootAvailable(): bool
    {
        $root = realpath($this->root);

        return $root !== false && is_dir($root);
    }

    /**
     * @throws GitReviewException INVALID_REPO_PATH when the root folder is missing.
     */
    private function root(): string
    {
        $root = realpath($this->root);
        if ($root === false || ! is_dir($root)) {
            throw GitReviewException::invalidPath('The repositories folder is not available (GIT_REVIEW_REPOS_ROOT).');
        }

        return $root;
    }

    /** A working copy (.git folder or file) or a bare repository. */
    private static function isRepository(string $path): bool
    {
        return file_exists($path.'/.git') || (is_file($path.'/HEAD') && is_dir($path.'/objects'));
    }
}
