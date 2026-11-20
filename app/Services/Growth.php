<?php

namespace App\Services;

final readonly class Growth
{
    /**
     * @param  list<int>  $cumulativeViews  running total of views, one point per week
     * @param  ?float  $streamsMultiplier  last 90 days vs the same span a year earlier; null when not growing
     * @param  ?float  $hoursMultiplier  same, for hours live
     * @param  ?array{label: string, streams: int}  $recordMonth  set when the current or previous month is the busiest on record
     */
    public function __construct(
        public array $cumulativeViews,
        public int $views,
        public int $streams,
        public float $hours,
        public ?float $streamsMultiplier,
        public ?float $hoursMultiplier,
        public ?array $recordMonth,
        public string $since,
    ) {}
}
