<?php

namespace App\Services;

use App\Models\Stream;
use App\Models\ViewerSnapshot;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;

/**
 * Daily viewer stats per channel, built from the snapshots the sync records.
 * Days are bucketed in the configured display timezone.
 */
class ViewerHistory
{
    /** @return Collection<int, Collection<string, DailyStat>> channel ID => (Y-m-d => stat) */
    public function forLastDays(int $days): Collection
    {
        $tz = config('streams.timezone');
        $from = CarbonImmutable::now($tz)->startOfDay()->subDays($days - 1);

        $snapshots = ViewerSnapshot::query()
            ->join('streams', 'streams.id', '=', 'viewer_snapshots.stream_id')
            ->where('captured_at', '>=', $from->utc())
            ->get(['streams.channel_id', 'viewer_snapshots.viewers', 'viewer_snapshots.captured_at']);

        $hours = $this->hoursLivePerDay($from);

        return $snapshots
            ->groupBy('channel_id')
            ->map(fn (Collection $rows, int $channelId) => $rows
                ->groupBy(fn (ViewerSnapshot $row) => $row->captured_at->setTimezone($tz)->toDateString())
                ->map(fn (Collection $day, string $date) => new DailyStat(
                    channelId: $channelId,
                    date: CarbonImmutable::parse($date, $tz),
                    peakViewers: $day->max('viewers'),
                    averageViewers: (int) round($day->avg('viewers')),
                    hoursLive: round($hours[$channelId][$date] ?? 0, 1),
                ))
                ->sortKeys());
    }

    /**
     * Total views (live + replay) of streams per channel, bucketed by the day
     * each stream started.
     *
     * @return array<int, array<string, int>> channel ID => (Y-m-d => views)
     */
    public function viewsPerDay(int $days): array
    {
        $tz = config('streams.timezone');
        $from = CarbonImmutable::now($tz)->startOfDay()->subDays($days - 1);
        $views = [];

        Stream::query()
            ->whereNotNull('total_views')
            ->where('started_at', '>=', $from->utc())
            ->get(['channel_id', 'started_at', 'total_views'])
            ->each(function (Stream $stream) use (&$views, $tz) {
                $day = $stream->started_at->setTimezone($tz)->toDateString();
                $views[$stream->channel_id][$day] = ($views[$stream->channel_id][$day] ?? 0) + $stream->total_views;
            });

        return $views;
    }

    /**
     * Hours each channel was live per day, splitting streams that cross midnight.
     *
     * @return array<int, array<string, float>>
     */
    private function hoursLivePerDay(CarbonImmutable $from): array
    {
        $tz = $from->timezone;
        $hours = [];

        $streams = Stream::query()
            ->whereNotNull('started_at')
            ->where(fn ($q) => $q->whereNull('ended_at')->orWhere('ended_at', '>=', $from->utc()))
            ->get(['channel_id', 'started_at', 'ended_at']);

        foreach ($streams as $stream) {
            $start = CarbonImmutable::parse($stream->started_at)->setTimezone($tz)->max($from);
            $end = CarbonImmutable::parse($stream->ended_at ?? now())->setTimezone($tz);

            foreach (CarbonPeriod::create($start->startOfDay(), '1 day', $end->startOfDay()) as $day) {
                $dayStart = CarbonImmutable::instance($day);
                $dayEnd = $dayStart->addDay();
                $seconds = $end->min($dayEnd)->getTimestamp() - $start->max($dayStart)->getTimestamp();

                if ($seconds > 0) {
                    $key = $dayStart->toDateString();
                    $hours[$stream->channel_id][$key] = ($hours[$stream->channel_id][$key] ?? 0) + $seconds / 3600;
                }
            }
        }

        return $hours;
    }
}
