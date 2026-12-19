<?php

declare(strict_types=1);

namespace App\Services\Logbook;

use App\Models\Project;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * File access for one project's vault ("{project_id}/..." on the logbook disk).
 *
 * Callers pass paths already normalised by VaultPath; this class only adds the
 * project prefix, so a vault can never read or write outside its own folder.
 */
final class Vault
{
    private readonly Filesystem $disk;

    private readonly string $root;

    public function __construct(Project $project)
    {
        $this->disk = Storage::disk(config('logbook.disk'));
        $this->root = (string) $project->getKey();
    }

    public function exists(string $path): bool
    {
        return $this->disk->exists($this->full($path));
    }

    public function fileExists(string $path): bool
    {
        return $this->disk->fileExists($this->full($path));
    }

    public function directoryExists(string $path): bool
    {
        return $this->disk->directoryExists($this->full($path));
    }

    /**
     * Read a note's content, or null when the file does not exist.
     */
    public function read(string $path): ?string
    {
        return $this->fileExists($path) ? $this->disk->get($this->full($path)) : null;
    }

    /**
     * Write a file atomically: write a hidden temp file, then rename it over the target,
     * so a crash never leaves a half-written note behind.
     *
     * @throws RuntimeException when the disk cannot be written.
     */
    public function write(string $path, string $content): void
    {
        $parent = VaultPath::parent($path);
        $temp = ($parent === '' ? '' : $parent.'/').'.'.Str::random(16).'.tmp';

        $this->disk->put($this->full($temp), $content);

        try {
            $this->disk->move($this->full($temp), $this->full($path));
        } finally {
            if ($this->disk->fileExists($this->full($temp))) {
                $this->disk->delete($this->full($temp));
            }
        }
    }

    public function delete(string $path): void
    {
        $this->disk->delete($this->full($path));
    }

    public function move(string $from, string $to): void
    {
        $this->disk->move($this->full($from), $this->full($to));
    }

    public function makeDirectory(string $path): void
    {
        $this->disk->makeDirectory($this->full($path));
    }

    public function deleteDirectory(string $path): void
    {
        $this->disk->deleteDirectory($this->full($path));
    }

    /**
     * Rename a folder with everything inside it.
     * Uses rename() because Flysystem has no directory move; the logbook disk is local in Phase 1.
     *
     * @throws RuntimeException when the rename fails.
     */
    public function moveDirectory(string $from, string $to): void
    {
        $parent = VaultPath::parent($to);

        if ($parent !== '') {
            $this->makeDirectory($parent);
        }

        if (! @rename($this->disk->path($this->full($from)), $this->disk->path($this->full($to)))) {
            throw new RuntimeException("Could not move folder \"{$from}\".");
        }
    }

    /**
     * All visible folders, relative to the vault root, sorted.
     *
     * @return list<string>
     */
    public function folders(): array
    {
        return $this->visible($this->disk->allDirectories($this->root));
    }

    /**
     * All visible Markdown files, relative to the vault root, sorted.
     *
     * @return list<string>
     */
    public function notes(): array
    {
        return array_values(array_filter(
            $this->visible($this->disk->allFiles($this->root)),
            fn (string $p) => str_ends_with(mb_strtolower($p), '.md'),
        ));
    }

    /**
     * Strip the project prefix and drop hidden entries (".obsidian", temp files, ...).
     *
     * @param  array<int, string>  $paths
     * @return list<string>
     */
    private function visible(array $paths): array
    {
        $prefix = $this->root.'/';
        $result = [];

        foreach ($paths as $path) {
            $relative = substr($path, strlen($prefix));

            if ($relative !== '' && ! preg_match('#(^|/)\.#', $relative)) {
                $result[] = $relative;
            }
        }

        sort($result, SORT_NATURAL | SORT_FLAG_CASE);

        return $result;
    }

    private function full(string $path): string
    {
        return $this->root.'/'.$path;
    }
}
