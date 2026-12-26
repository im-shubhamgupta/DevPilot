<?php

return [

    /*
    | Minutes the confidential section of the Settings page stays unlocked
    | after the admin re-enters their password.
    */
    'unlock_minutes' => (int) env('SETTINGS_UNLOCK_MINUTES', 5),

    /*
    | Wrong passwords allowed before unlocking is blocked, and for how long (seconds).
    */
    'unlock_max_attempts' => 5,
    'unlock_lockout_seconds' => 15 * 60,

];
