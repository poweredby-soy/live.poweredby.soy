<?php

return [

    /*
    | The streamers on the board, by YouTube handle. Add one here and the
    | next sync looks it up and backfills its past streams. Remove one and
    | it leaves the board, but its recorded history is kept.
    */
    'channels' => [
        '@VeganPixieWarrior',
        '@ThatChipGuy',
        '@alex.activism',
        '@The40yearoldVegan',
        '@itsmelandstevelive',
        '@b12babe',
        '@DieRadikaleVeganerin',
        '@John.AR.Activism',
        '@vegangaze',
        '@jemlettuce',
        '@jackhiggs269',
        '@plantgeezer',
    ],

    /*
    | How far back a newly added channel's streams are backfilled.
    */
    'backfill_months' => 12,

    /*
    | Timezone used to bucket viewer history into days and to show times.
    */
    'timezone' => env('STREAMS_TIMEZONE', 'Europe/Amsterdam'),

    /*
    | How many weeks of history the dashboard charts show.
    */
    'history_weeks' => (int) env('STREAMS_HISTORY_WEEKS', 12),

    /*
    | Public source code, linked in the footer.
    */
    'repository' => 'https://github.com/poweredby-soy/live.poweredby.soy',

];
