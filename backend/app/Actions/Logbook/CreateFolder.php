<?php

declare(strict_types=1);

namespace App\Actions\Logbook;

use App\Exceptions\LogbookException;
use App\Models\Project;
use App\Services\Logbook\Vault;
use App\Services\Logbook\VaultPath;

class CreateFolder
{
    /**
     * Create a folder (and missing parents). Returns the normalised path.
     *
     * @throws LogbookException INVALID_PATH or PATH_EXISTS.
     */
    public function handle(Project $project, string $path): string
    {
        $path = VaultPath::normalize($path);
        $vault = new Vault($project);

        if ($vault->exists($path)) {
            throw LogbookException::pathExists($path);
        }

        $vault->makeDirectory($path);

        return $path;
    }
}
