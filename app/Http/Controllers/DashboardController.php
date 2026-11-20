<?php

namespace App\Http\Controllers;

use App\Models\Channel;
use App\Models\Stream;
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
        'guide' => 'TV guide',
        'board' => 'Big board',
        'stories' => 'Stories',
        'zine' => 'Zine',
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

        // Viewer counts over the current live stream, for sparklines.
        $sparklines = $channels
            ->filter(fn (Channel $c) => $c->liveStream)
            ->mapWithKeys(fn (Channel $c) => [$c->id => $c->liveStream->snapshots()->orderBy('captured_at')->pluck('viewers')->all()]);

        // Every stream in a window around now, for timeline layouts.
        $windowStart = CarbonImmutable::now($tz)->startOfDay()->subDays(6);
        $windowEnd = CarbonImmutable::now($tz)->startOfDay()->addDays(4);
        $timeline = Stream::query()
            ->whereIn('channel_id', $channels->pluck('id'))
            ->where(fn ($q) => $q->where('started_at', '>=', $windowStart->utc())
                ->orWhere(fn ($q) => $q->upcoming()->where('scheduled_start_at', '<', $windowEnd->utc())))
            ->get()
            ->groupBy('channel_id');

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
            'timeline' => $timeline,
            'windowStart' => $windowStart,
            'windowEnd' => $windowEnd,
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
