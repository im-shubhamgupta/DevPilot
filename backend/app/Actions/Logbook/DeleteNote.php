<?php

declare(strict_types=1);

namespace App\Actions\Logbook;

use App\Models\LogbookNote;
use App\Services\Logbook\Vault;

class DeleteNote
{
    /**
     * Delete the note file and its index row (links and tags cascade).
     */
    public function handle(LogbookNote $note): void
    {
        $vault = new Vault($note->project);

        if ($vault->fileExists($note->path)) {
            $vault->delete($note->path);
        }

        $note->delete();
    }
}
