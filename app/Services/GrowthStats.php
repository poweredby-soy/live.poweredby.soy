<?php

namespace App\Services;

use App\Models\Stream;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Collective, year-over-year numbers for the board. Growth is measured in
 * streams and hours, which are final once a stream ends; views keep rising
 * for weeks through replays, so recent views would understate growth and
 * are only used as a running total.
 */
class GrowthStats
{
    public function forLastYear(): Growth
    {
        $tz = config('streams.timezone');
        $now = CarbonImmutable::now($tz);
        $from = $now->subYear();

        /** @var Collection<int, Stream> $streams */
        $streams = Stream::ofFollowedChannels()
            ->where('started_at', '>=', $from->utc())
            ->orderBy('started_at')
            ->get(['started_at', 'ended_at', 'total_views']);

        $hours = fn (Collection $set) => $set->sum(fn (Stream $s) => $s->started_at->diffInMinutes($s->ended_at ?? now())) / 60;
        $between = fn (CarbonImmutable $a, CarbonImmutable $b) => $streams->filter(fn (Stream $s) => $s->started_at->between($a, $b));

        $recent = $between($now->subDays(90), $now);
        $yearAgo = $between($from, $from->addDays(90));

        return new Growth(
            cumulativeViews: $this->cumulativeWeekly($streams, $from, $now),
            views: (int) $streams->sum('total_views'),
            streams: $streams->count(),
            hours: round($hours($streams)),
            streamsMultiplier: $this->multiplier($recent->count(), $yearAgo->count()),
            hoursMultiplier: $this->multiplier($hours($recent), $hours($yearAgo)),
            recordMonth: $this->recordMonth($streams, $now),
            since: $from->format('F Y'),
        );
    }

    /** Only report growth; a flat or shrinking span returns null. */
    private function multiplier(float $now, float $then): ?float
    {
        if ($then <= 0 || $now / $then < 1.1) {
            return null;
        }

        return round($now / $then, 1);
    }

    /** @return list<int> */
    private function cumulativeWeekly(Collection $streams, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $weeks = (int) ceil($from->diffInWeeks($to));
        $perWeek = array_fill(0, $weeks + 1, 0);

        foreach ($streams as $stream) {
            $perWeek[min($weeks, (int) floor($from->diffInWeeks($stream->started_at)))] += $stream->total_views ?? 0;
        }

        $running = 0;
        foreach ($perWeek as $i => $views) {
            $perWeek[$i] = $running += $views;
        }

        return $perWeek;
    }

    /** @return ?array{label: string, streams: int} */
    private function recordMonth(Collection $streams, CarbonImmutable $now): ?array
    {
        $byMonth = $streams->countBy(fn (Stream $s) => $s->started_at->setTimezone($now->timezone)->format('Y-m'));

        if ($byMonth->count() < 3) {
            return null;
        }

        $best = $byMonth->sortDesc()->keys()->first();
        $recentMonths = [$now->format('Y-m'), $now->subMonthNoOverflow()->format('Y-m')];

        if (! in_array($best, $recentMonths, true)) {
            return null;
        }

        return [
            'label' => CarbonImmutable::createFromFormat('Y-m', $best, $now->timezone)->format('F'),
            'streams' => $byMonth[$best],
        ];
    }
}
