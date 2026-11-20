<?php

namespace App\Http\Controllers;

use App\Models\Channel;
use App\Models\Stream;
use App\Models\ViewerSnapshot;
use App\Services\GrowthStats;
use App\Services\ViewerHistory;
use App\Services\YouTube\StreamSync;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Cache;

class DashboardController extends Controller
{
    private const PALETTE = ['#16a34a', '#db2777', '#2563eb', '#ea580c', '#7c3aed', '#0891b2', '#ca8a04', '#dc2626', '#4f46e5', '#0d9488', '#c026d3', '#65a30d'];

    public function __invoke(ViewerHistory $history, GrowthStats $growth): View
    {
        $tz = config('streams.timezone');

        $channels = Channel::followed()
            ->whereNotNull('youtube_id')
            ->orderBy('id')
            ->with(['liveStream', 'nextStream', 'lastStream'])
            ->get()
            ->each(fn (Channel $c, int $i) => $c->setAttribute('color', self::PALETTE[$i % count(self::PALETTE)]));

        $upcoming = Stream::upcoming()
            ->whereIn('channel_id', $channels->pluck('id'))
            ->with('channel')
            ->orderBy('scheduled_start_at')
            ->get()
            // An overdue schedule on a channel that's live was replaced by another stream.
            ->reject(fn (Stream $s) => $s->scheduled_start_at->isPast() && $channels->firstWhere('id', $s->channel_id)?->liveStream)
            ->take(4)
            ->values();

        return view('dashboard', [
            'channels' => $channels,
            'upcoming' => $upcoming,
            'totalLive' => $channels->sum(fn (Channel $c) => $c->liveStream?->viewers ?? 0),
            'today' => $this->today($channels->pluck('id')->all(), $tz),
            'year' => $history->perWeek(52),
            'growth' => $growth->forLastYear(),
            'tz' => $tz,
            'lastSync' => ($at = Cache::get(StreamSync::LAST_SYNC_KEY)) ? CarbonImmutable::createFromTimestamp($at) : null,
        ]);
    }

    /**
     * Combined numbers for today.
     *
     * @param  list<int>  $channelIds
     * @return array{peak: int, streams: int, hours: float}
     */
    private function today(array $channelIds, string $tz): array
    {
        $start = CarbonImmutable::now($tz)->startOfDay()->utc();

        $streams = Stream::query()
            ->whereIn('channel_id', $channelIds)
            ->where('started_at', '>=', $start)
            ->get(['started_at', 'ended_at']);

        // Snapshots from one sync pass share a minute: take each channel's max
        // in that minute (two passes can land in one), then sum across channels.
        $peak = ViewerSnapshot::query()
            ->join('streams', 'streams.id', '=', 'viewer_snapshots.stream_id')
            ->whereIn('streams.channel_id', $channelIds)
            ->where('captured_at', '>=', $start)
            ->get(['streams.channel_id', 'viewer_snapshots.viewers', 'viewer_snapshots.captured_at'])
            ->toBase()
            ->groupBy(fn ($row) => $row->captured_at->format('Y-m-d H:i'))
            ->map(fn ($minute) => $minute->groupBy('channel_id')->map->max('viewers')->sum())
            ->max() ?? 0;

        return [
            'peak' => $peak,
            'streams' => $streams->count(),
            'hours' => round($streams->sum(fn (Stream $s) => $s->started_at->diffInMinutes($s->ended_at ?? now())) / 60, 1),
        ];
    }
}
