<?php

return [

    /*
    | Filesystem disk that stores the vaults (see config/filesystems.php).
    */
    'disk' => 'logbook',

    /*
    | Largest note (in bytes) that can be saved through the API.
    */
    'max_note_bytes' => (int) env('LOGBOOK_MAX_NOTE_BYTES', 2 * 1024 * 1024),

    /*
    | Maximum number of rows returned by search and tag lookups.
    */
    'max_results' => 50,

];
