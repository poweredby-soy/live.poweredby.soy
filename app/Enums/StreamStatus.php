<?php

namespace App\Enums;

enum StreamStatus: string
{
    case Upcoming = 'upcoming';
    case Live = 'live';
    case Ended = 'ended';
}
