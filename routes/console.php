<?php

use Illuminate\Support\Facades\Schedule;

// ~3 channels x 720 runs + 720 = roughly 2,900 of the 10,000 daily quota units.
Schedule::command('streams:sync')->everyTwoMinutes()->withoutOverlapping();
