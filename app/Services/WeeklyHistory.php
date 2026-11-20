<?php

namespace App\Services;

use Carbon\CarbonImmutable;

final readonly class WeeklyHistory
{
    /**
     * @param  list<CarbonImmutable>  $weeks  Monday of each week, oldest first
     * @param  array<int, array{peak: list<?int>, average: list<?int>, views: list<?int>, hours: list<float>, streams: list<int>}>  $channels
     */
    public function __construct(
        public array $weeks,
        public array $channels,
    ) {}

    /** @return array{peak: list<?int>, average: list<?int>, views: list<?int>, hours: list<float>, streams: list<int>} */
    public function forChannel(int $channelId): array
    {
        $empty = array_fill(0, count($this->weeks), null);

        return $this->channels[$channelId] ?? [
            'peak' => $empty,
            'average' => $empty,
            'views' => $empty,
            'hours' => array_fill(0, count($this->weeks), 0.0),
            'streams' => array_fill(0, count($this->weeks), 0),
        ];
    }

    /**
     * One metric summed across all channels per week.
     *
     * @return list<int|float>
     */
    public function together(string $metric): array
    {
        $sum = array_fill(0, count($this->weeks), 0);

        foreach ($this->channels as $series) {
            foreach ($series[$metric] as $i => $value) {
                $sum[$i] += $value ?? 0;
            }
        }

        return $sum;
    }

    public function isEmpty(): bool
    {
        return collect($this->channels)->every(fn ($s) => array_filter($s['views']) === [] && array_filter($s['peak']) === []);
    }
}
