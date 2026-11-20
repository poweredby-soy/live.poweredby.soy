<?php

namespace App\Http\Controllers;

use App\Models\Channel;
use App\Models\Stream;
use App\Services\ViewerHistory;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Contracts\View\View;

class DashboardController extends Controller
{
    private const PALETTE = ['#16a34a', '#db2777', '#2563eb', '#ea580c', '#7c3aed', '#0891b2'];

    public function __invoke(ViewerHistory $history): View
    {
        $tz = config('streams.timezone');
        $days = config('streams.history_days');

        $channels = Channel::query()
            ->whereIn('handle', config('streams.channels'))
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
        $dates = collect(CarbonPeriod::create(CarbonImmutable::now($tz)->subDays($days - 1), CarbonImmutable::now($tz)))
            ->map(fn ($d) => $d->toDateString());

        $chart = [
            'labels' => $dates->map(fn ($d) => CarbonImmutable::parse($d)->format('M j'))->all(),
            'datasets' => $channels->values()->map(fn (Channel $c, int $i) => [
                'label' => $c->displayName(),
                'color' => self::PALETTE[$i % count(self::PALETTE)],
                'peak' => $dates->map(fn ($d) => $stats[$c->id][$d]->peakViewers ?? null)->all(),
                'average' => $dates->map(fn ($d) => $stats[$c->id][$d]->averageViewers ?? null)->all(),
            ])->all(),
        ];

        return view('dashboard', [
            'channels' => $channels,
            'upcoming' => $upcoming,
            'stats' => $stats,
            'chart' => $chart,
            'tz' => $tz,
            'days' => $days,
            'hasHistory' => $stats->isNotEmpty(),
        ]);
    }
}
