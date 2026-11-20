<?php

namespace App\Services;

use Carbon\CarbonImmutable;

final readonly class DailyStat
{
    public function __construct(
        public int $channelId,
        public CarbonImmutable $date,
        public int $peakViewers,
        public int $averageViewers,
        public float $hoursLive,
    ) {}
}
