<?php

declare(strict_types=1);

namespace App\Services\Logbook;

use App\Exceptions\LogbookException;

/**
 * Validates and normalises paths inside a vault.
 *
 * Every path that reaches the filesystem goes through this class, so it is the
 * guard against path traversal ("../"), absolute paths and hidden/system files.
 */
final class VaultPath
{
    public const MAX_SEGMENT_LENGTH = 120;

    public const MAX_PATH_LENGTH = 500;

    /**
     * Normalise a relative folder or file path ("a//b/" → "a/b").
     *
     * @throws LogbookException INVALID_PATH when the path is empty, absolute-looking,
     *                          contains "." / ".." segments, hidden segments or forbidden characters.
     */
    public static function normalize(string $path): string
    {
        $path = trim($path);

        if ($path === '' || str_contains($path, '\\')) {
            throw LogbookException::invalidPath('Enter a valid name. Backslashes are not allowed.');
        }

        $segments = array_values(array_filter(explode('/', $path), fn (string $s) => $s !== ''));

        if ($segments === []) {
            throw LogbookException::invalidPath('Enter a valid name.');
        }

        foreach ($segments as $segment) {
            self::assertSegment($segment);
        }

        $normalized = implode('/', $segments);

        if (mb_strlen($normalized) > self::MAX_PATH_LENGTH) {
            throw LogbookException::invalidPath('The path is too long.');
        }

        return $normalized;
    }

    /**
     * Normalise a note path and make sure it ends with ".md".
     *
     * @throws LogbookException INVALID_PATH (see normalize()).
     */
    public static function note(string $path): string
    {
        $path = self::normalize($path);

        if (! str_ends_with(mb_strtolower($path), '.md')) {
            $path .= '.md';
        } else {
            $path = mb_substr($path, 0, -3).'.md';
        }

        if (self::title($path) === '') {
            throw LogbookException::invalidPath('Enter a note name.');
        }

        // Appending ".md" may push the last segment or the whole path over the limit.
        return self::normalize($path);
    }

    /**
     * Note title = file name without the ".md" extension ("Projects/Plan.md" → "Plan").
     */
    public static function title(string $notePath): string
    {
        return preg_replace('/\.md$/i', '', basename($notePath)) ?? '';
    }

    /**
     * Lower-case key of a note title, used to resolve [[Title]] links.
     */
    public static function titleKey(string $notePath): string
    {
        return mb_strtolower(self::title($notePath));
    }

    /**
     * Lower-case key of the full path without ".md", used to resolve [[folder/Title]] links.
     */
    public static function pathKey(string $notePath): string
    {
        return mb_strtolower(preg_replace('/\.md$/i', '', $notePath) ?? '');
    }

    /**
     * Parent folder of a path, or '' for the vault root.
     */
    public static function parent(string $path): string
    {
        $parent = dirname($path);

        return $parent === '.' ? '' : $parent;
    }

    /**
     * Whether $path equals $folder or lies inside it.
     */
    public static function isInside(string $path, string $folder): bool
    {
        return $path === $folder || str_starts_with($path, $folder.'/');
    }

    private static function assertSegment(string $segment): void
    {
        if ($segment === '.' || $segment === '..') {
            throw LogbookException::invalidPath('"." and ".." are not allowed in names.');
        }

        if (str_starts_with($segment, '.')) {
            throw LogbookException::invalidPath('Names cannot start with a dot.');
        }

        if (! mb_check_encoding($segment, 'UTF-8') || preg_match('/[\x00-\x1F\x7F<>:"|?*]/u', $segment) === 1) {
            throw LogbookException::invalidPath('Names cannot contain < > : " | ? * or control characters.');
        }

        if (mb_strlen($segment) > self::MAX_SEGMENT_LENGTH) {
            throw LogbookException::invalidPath('A name can be at most '.self::MAX_SEGMENT_LENGTH.' characters.');
        }

        if (trim($segment) !== $segment) {
            throw LogbookException::invalidPath('Names cannot start or end with spaces.');
        }
    }
}
