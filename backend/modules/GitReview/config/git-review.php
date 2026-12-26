<?php

return [

    /*
    | Folder that holds the repositories the module may read. Repositories are
    | registered by their path relative to this folder; nothing outside it is
    | ever read. In Docker this is a read-only mount (compose.yaml).
    */
    'repos_root' => env('GIT_REVIEW_REPOS_ROOT', '/repos'),

    // Git executable.
    'git_binary' => env('GIT_REVIEW_GIT_BINARY', 'git'),

    // Seconds one Git command may run before it is stopped.
    'timeout' => (int) env('GIT_REVIEW_TIMEOUT', 20),

    // Largest Git output accepted from one command, in bytes.
    'max_output_bytes' => (int) env('GIT_REVIEW_MAX_OUTPUT_BYTES', 20 * 1024 * 1024),

    // Time zone used to read review dates: "2026-12-10" means the end of that day here.
    'timezone' => env('GIT_REVIEW_TIMEZONE', 'Asia/Kolkata'),

    // Most commits one compare lists; more are cut off with a warning.
    'max_commits' => (int) env('GIT_REVIEW_MAX_COMMITS', 500),

    // Most lines one file diff returns; longer diffs are cut off with a flag.
    'max_diff_lines' => (int) env('GIT_REVIEW_MAX_DIFF_LINES', 20000),

    /*
    | Audit log: one line per Git command (who, which repo, arguments, result,
    | time taken). File: storage/logs/git-review-YYYY-MM-DD.log, kept `days` days.
    | Git output itself (code) is never logged.
    */
    'log' => [
        'level' => env('GIT_REVIEW_LOG_LEVEL', 'info'),
        'days' => (int) env('GIT_REVIEW_LOG_DAYS', 30),
        // Logs tab in the UI (developer tracking). On by default only when APP_ENV=local.
        'viewer' => (bool) env('GIT_REVIEW_LOG_VIEWER', env('APP_ENV') === 'local'),
    ],

];
