<?php

return [

    /*
    | YouTube handles to follow. Override with a comma-separated
    | STREAM_CHANNELS value in .env.
    */
    'channels' => array_values(array_filter(array_map(
        'trim',
        explode(',', env('STREAM_CHANNELS', '@VeganPixieWarrior,@ThatChipGuy,@alex.activism')),
    ))),

    /*
    | Timezone used to bucket viewer history into days and to show times.
    */
    'timezone' => env('STREAMS_TIMEZONE', 'Europe/Amsterdam'),

    /*
    | How many days of history the dashboard shows.
    */
    'history_days' => (int) env('STREAMS_HISTORY_DAYS', 30),

];
