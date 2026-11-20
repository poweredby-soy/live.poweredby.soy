<?php

use Illuminate\Support\Facades\Schedule;

// Full pass: new streams, schedule changes, view counts. ~(channels + 1) x 720 quota units a day.
Schedule::command('streams:sync')->everyTwoMinutes()->withoutOverlapping();

// Viewer counts between full passes, only while someone is live. At most 2,880 units a day.
Schedule::command('streams:poll-live')->everyThirtySeconds()->withoutOverlapping();
