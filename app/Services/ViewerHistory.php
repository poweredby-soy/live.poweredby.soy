<?php

namespace App\Services;

use App\Models\Channel;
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
     * Per-channel weekly series (weeks start Monday in the display timezone):
     * peak and average concurrent viewers from snapshots, and views, hours
     * and stream count credited to the week each stream started.
     */
    public function perWeek(int $weeks): WeeklyHistory
    {
        $tz = config('streams.timezone');
        $from = CarbonImmutable::now($tz)->startOfWeek()->subWeeks($weeks - 1);
        $index = fn ($time) => min($weeks - 1, intdiv((int) $from->diffInDays(CarbonImmutable::parse($time)->setTimezone($tz)), 7));
        $blank = fn ($value) => array_fill(0, $weeks, $value);
        $series = [];
        $init = function (int $channelId) use (&$series, $blank) {
            $series[$channelId] ??= ['peak' => $blank(null), 'average' => $blank(null), 'views' => $blank(null), 'hours' => $blank(0.0), 'streams' => $blank(0)];
        };

        ViewerSnapshot::query()
            ->join('streams', 'streams.id', '=', 'viewer_snapshots.stream_id')
            ->whereIn('streams.channel_id', Channel::followed()->select('id'))
            ->where('captured_at', '>=', $from->utc())
            ->get(['streams.channel_id', 'viewer_snapshots.viewers', 'viewer_snapshots.captured_at'])
            ->groupBy(fn ($row) => $row->channel_id.'|'.$index($row->captured_at))
            ->each(function (Collection $rows, string $key) use (&$series, $init) {
                [$channelId, $week] = array_map('intval', explode('|', $key));
                $init($channelId);
                $series[$channelId]['peak'][$week] = $rows->max('viewers');
                $series[$channelId]['average'][$week] = (int) round($rows->avg('viewers'));
            });

        Stream::ofFollowedChannels()
            ->where('started_at', '>=', $from->utc())
            ->get(['channel_id', 'started_at', 'ended_at', 'total_views'])
            ->each(function (Stream $stream) use (&$series, $init, $index) {
                $init($stream->channel_id);
                $week = $index($stream->started_at);
                $series[$stream->channel_id]['streams'][$week]++;
                $series[$stream->channel_id]['hours'][$week] += $stream->started_at->diffInMinutes($stream->ended_at ?? now()) / 60;
                if ($stream->total_views !== null) {
                    $series[$stream->channel_id]['views'][$week] = ($series[$stream->channel_id]['views'][$week] ?? 0) + $stream->total_views;
                }
            });

        return new WeeklyHistory(
            weeks: array_map(fn (int $i) => $from->addWeeks($i), range(0, $weeks - 1)),
            channels: $series,
        );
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
