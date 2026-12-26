<?php

declare(strict_types=1);

namespace Modules\GitReview\Services\Git;

/**
 * Checks branch names before they reach Git, following git-check-ref-format rules,
 * plus: no leading "-", so a name can never be read as a command-line option.
 */
final class RefName
{
    /**
     * @param  string  $name  Short branch name, e.g. "dev_master", "feature/login" or "origin/dev_master".
     * @return bool True when Git would accept it as a branch name.
     */
    public static function isValid(string $name): bool
    {
        if ($name === '' || strlen($name) > 255 || $name === '@') {
            return false;
        }

        // Control characters, space and ~ ^ : ? * [ \ are never allowed.
        if (preg_match('/[\x00-\x20\x7f~^:?*\[\\\\]/', $name)) {
            return false;
        }

        if (str_starts_with($name, '-') || str_starts_with($name, '/') || str_ends_with($name, '/')
            || str_ends_with($name, '.') || str_contains($name, '..') || str_contains($name, '//')
            || str_contains($name, '@{')) {
            return false;
        }

        foreach (explode('/', $name) as $part) {
            if (str_starts_with($part, '.') || str_ends_with($part, '.lock')) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  string  $ref  Full branch ref as listed by the branch API, e.g. "refs/heads/dev_master" or "refs/remotes/origin/main".
     * @return bool True for a valid local or remote-tracking branch ref. Tags and other refs are refused.
     */
    public static function isValidBranchRef(string $ref): bool
    {
        foreach (['refs/heads/', 'refs/remotes/'] as $prefix) {
            if (str_starts_with($ref, $prefix)) {
                return self::isValid(substr($ref, strlen($prefix)));
            }
        }

        return false;
    }
}
