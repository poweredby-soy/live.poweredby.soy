<?php

return [

    /*
    | Timezone used to bucket viewer history into days and to show times.
    */
    'timezone' => env('STREAMS_TIMEZONE', 'Europe/Amsterdam'),

    /*
    | How many days of history the dashboard shows.
    */
    'history_days' => (int) env('STREAMS_HISTORY_DAYS', 30),

];
