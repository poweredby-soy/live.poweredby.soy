<?php

namespace App\Http\Controllers;

use App\Models\Channel;
use App\Models\Stream;
use App\Models\ViewerSnapshot;
use App\Services\ViewerHistory;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    private const PALETTE = ['#16a34a', '#db2777', '#2563eb', '#ea580c', '#7c3aed', '#0891b2', '#ca8a04', '#dc2626', '#4f46e5', '#0d9488', '#c026d3', '#65a30d'];

    /** Prototype designs, selectable with ?design=… */
    public const DESIGNS = [
        'classic' => 'Classic',
        'board' => 'Big board',
        'feed' => 'Feed',
    ];

    public function __invoke(Request $request, ViewerHistory $history): View
    {
        $design = array_key_exists($request->query('design'), self::DESIGNS) ? $request->query('design') : 'classic';
        $tz = config('streams.timezone');
        $days = config('streams.history_days');

        $channels = Channel::query()
            ->whereNotNull('youtube_id')
            ->with(['liveStream', 'nextStream', 'lastStream'])
            ->get()
            ->sortBy(fn (Channel $c) => [$c->liveStream ? 0 : 1, $c->nextStream?->scheduled_start_at?->getTimestamp() ?? PHP_INT_MAX])
            ->values();

        $upcoming = Stream::upcoming()
            ->whereIn('channel_id', $channels->pluck('id'))
            ->with('channel')
            ->orderBy('scheduled_start_at')
            ->get()
            // An overdue schedule on a channel that's live was replaced by another stream.
            ->reject(fn (Stream $s) => $s->scheduled_start_at->isPast() && $channels->firstWhere('id', $s->channel_id)?->liveStream)
            ->take(10)
            ->values();

        $stats = $history->forLastDays($days);
        $views = $history->viewsPerDay($days);
        $dates = collect(CarbonPeriod::create(CarbonImmutable::now($tz)->subDays($days - 1), CarbonImmutable::now($tz)))
            ->map(fn ($d) => $d->toDateString());

        $chart = [
            'labels' => $dates->map(fn ($d) => CarbonImmutable::parse($d)->format('M j'))->all(),
            'datasets' => $channels->values()->map(fn (Channel $c, int $i) => [
                'label' => $c->displayName(),
                'color' => self::PALETTE[$i % count(self::PALETTE)],
                'peak' => $dates->map(fn ($d) => $stats[$c->id][$d]->peakViewers ?? null)->all(),
                'average' => $dates->map(fn ($d) => $stats[$c->id][$d]->averageViewers ?? null)->all(),
                'views' => $dates->map(fn ($d) => $views[$c->id][$d] ?? null)->all(),
            ])->all(),
        ];

        $channels->each(fn (Channel $c, int $i) => $c->setAttribute('color', self::PALETTE[$i % count(self::PALETTE)]));

        $todayStart = CarbonImmutable::now($tz)->startOfDay();
        $todaySnapshots = ViewerSnapshot::query()
            ->join('streams', 'streams.id', '=', 'viewer_snapshots.stream_id')
            ->where('captured_at', '>=', $todayStart->utc())
            ->orderBy('captured_at')
            ->get(['streams.channel_id', 'viewer_snapshots.viewers', 'viewer_snapshots.captured_at']);

        // Today's viewer counts per live channel (across restarts), for sparklines.
        $sparklines = $todaySnapshots->toBase()
            ->groupBy('channel_id')
            ->only($channels->filter(fn (Channel $c) => $c->liveStream)->pluck('id'))
            ->map(fn ($rows) => $rows->pluck('viewers')->all());

        $streamsToday = Stream::query()
            ->whereIn('channel_id', $channels->pluck('id'))
            ->where('started_at', '>=', $todayStart->utc())
            ->get(['started_at', 'ended_at']);

        $today = [
            // Snapshots from one sync pass share a minute: take each channel's max
            // in that minute (two passes can land in one), then sum across channels.
            'peak' => $todaySnapshots->toBase()
                ->groupBy(fn ($row) => $row->captured_at->format('Y-m-d H:i'))
                ->map(fn ($minute) => $minute->groupBy('channel_id')->map->max('viewers')->sum())
                ->max() ?? 0,
            'streams' => $streamsToday->count(),
            'hours' => round($streamsToday->sum(fn (Stream $s) => $s->started_at->diffInMinutes($s->ended_at ?? now())) / 60, 1),
        ];

        // Per-channel totals over the chart window.
        $totals = $channels->mapWithKeys(fn (Channel $c) => [$c->id => [
            'views' => array_sum($views[$c->id] ?? []),
            'streams' => $c->streams()->where('started_at', '>=', now()->subDays($days))->count(),
            'todayPeak' => $stats[$c->id][now($tz)->toDateString()]->peakViewers ?? null,
            'dailyViews' => $dates->map(fn ($d) => $views[$c->id][$d] ?? 0)->values()->all(),
        ]]);

        $recent = Stream::query()
            ->whereIn('channel_id', $channels->pluck('id'))
            ->where('status', 'ended')
            ->with('channel')
            ->latest('started_at')
            ->limit(12)
            ->get();

        return view("designs.{$design}", [
            'design' => $design,
            'designs' => self::DESIGNS,
            'sparklines' => $sparklines,
            'totals' => $totals,
            'today' => $today,
            'recent' => $recent,
            'totalLive' => $channels->sum(fn (Channel $c) => $c->liveStream?->viewers ?? 0),
            'channels' => $channels,
            'upcoming' => $upcoming,
            'chart' => $chart,
            'tz' => $tz,
            'days' => $days,
            'hasHistory' => $stats->isNotEmpty() || $views !== [],
        ]);
    }
}
