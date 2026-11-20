<?php

return [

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
