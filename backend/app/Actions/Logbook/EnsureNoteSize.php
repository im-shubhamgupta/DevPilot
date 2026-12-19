<?php

declare(strict_types=1);

namespace App\Actions\Logbook;

use App\Exceptions\LogbookException;

final class EnsureNoteSize
{
    /**
     * @throws LogbookException NOTE_TOO_LARGE when the content exceeds logbook.max_note_bytes.
     */
    public static function check(string $content): void
    {
        $max = (int) config('logbook.max_note_bytes');

        if (strlen($content) > $max) {
            throw LogbookException::tooLarge($max);
        }
    }
}
