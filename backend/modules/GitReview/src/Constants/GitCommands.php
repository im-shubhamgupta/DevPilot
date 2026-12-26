<?php

declare(strict_types=1);

namespace Modules\GitReview\Constants;

/**
 * The Git subcommands Git Review may run. This is the one place to allow or block a command:
 * GitRunner refuses anything not listed here (GIT_NOT_ALLOWED, logged as "refused").
 *
 * Only commands that read the repository belong here. Never add commands that change it or
 * reach the network (push, commit, checkout, reset, fetch, pull, config, gc, ...).
 * Adding or removing one needs a change in tests/Unit/GitCommandsTest.php.
 */
final class GitCommands
{
    /** Subcommands that only read the repository (merge-base only computes a common ancestor). */
    public const ALLOWED = [
        'rev-parse',
        'rev-list',
        'for-each-ref',
        'log',
        'show',
        'diff',
        'blame',
        'cat-file',
        'ls-tree',
        'merge-base',
    ];

    /**
     * Whether a subcommand may run. Exact, case-sensitive match.
     *
     * @param  string  $subcommand  First Git argument, e.g. "log".
     */
    public static function isAllowed(string $subcommand): bool
    {
        return in_array($subcommand, self::ALLOWED, true);
    }
}
