<!DOCTYPE html>
<html lang="en" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta http-equiv="refresh" content="120">
    <title>{{ $channels->contains(fn ($c) => $c->liveStream) ? '🔴 ' : '' }}Vegan streams</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-full bg-stone-50 text-stone-900 antialiased">
<main class="mx-auto max-w-5xl px-4 py-10 space-y-10">
    <header class="flex items-baseline justify-between">
        <h1 class="text-2xl font-semibold tracking-tight">Vegan streams</h1>
        <p class="text-sm text-stone-500">Updated {{ now($tz)->format('H:i') }} · refreshes every 2 min</p>
    </header>

    @if ($channels->isEmpty())
        <div class="rounded-xl border border-amber-200 bg-amber-50 p-5 text-amber-900">
            No channels synced yet. Set <code>YOUTUBE_API_KEY</code> in <code>.env</code> and run
            <code>php artisan streams:sync</code>.
        </div>
    @endif

    {{-- Who's live --}}
    <section class="grid gap-4 sm:grid-cols-3">
        @foreach ($channels as $channel)
            @php($live = $channel->liveStream)
            <article @class([
                'rounded-xl border bg-white p-5 shadow-sm flex flex-col gap-4',
                'border-red-300 ring-2 ring-red-100' => $live,
                'border-stone-200' => ! $live,
            ])>
                <a href="{{ $channel->url() }}" target="_blank" rel="noopener" class="flex items-center gap-3 group">
                    @if ($channel->thumbnail_url)
                        <img src="{{ $channel->thumbnail_url }}" alt="" class="size-11 rounded-full">
                    @endif
                    <div class="min-w-0">
                        <h2 class="font-medium truncate group-hover:underline">{{ $channel->displayName() }}</h2>
                        <p class="text-xs text-stone-500 truncate">{{ $channel->handle }}</p>
                    </div>
                </a>

                @if ($live)
                    <div class="space-y-2">
                        <div class="flex items-center gap-2">
                            <span class="relative flex size-2.5">
                                <span class="absolute inline-flex size-full animate-ping rounded-full bg-red-400 opacity-75"></span>
                                <span class="relative inline-flex size-2.5 rounded-full bg-red-600"></span>
                            </span>
                            <span class="text-sm font-semibold text-red-600">LIVE</span>
                            <span class="text-sm text-stone-500">since {{ $live->started_at->setTimezone($tz)->format('H:i') }}</span>
                        </div>
                        <p class="text-3xl font-semibold tabular-nums">
                            {{ $live->viewers !== null ? number_format($live->viewers) : '—' }}
                            <span class="text-sm font-normal text-stone-500">{{ $live->viewers !== null ? 'watching' : 'viewer count hidden' }}</span>
                        </p>
                        <a href="{{ $live->url() }}" target="_blank" rel="noopener" class="block text-sm text-stone-700 hover:underline line-clamp-2">{{ $live->title }}</a>
                    </div>
                @elseif ($next = $channel->nextStream)
                    <div class="space-y-1">
                        <p class="text-sm font-medium text-emerald-700">Next stream</p>
                        <p class="text-lg font-semibold">{{ $next->scheduledLabel($tz) }}</p>
                        <a href="{{ $next->url() }}" target="_blank" rel="noopener" class="block text-sm text-stone-600 hover:underline line-clamp-2">{{ $next->title }}</a>
                    </div>
                @else
                    <div class="space-y-1 text-sm text-stone-500">
                        <p>Offline</p>
                        @if ($last = $channel->lastStream)
                            <p>Last live {{ $last->ended_at->diffForHumans() }}</p>
                        @endif
                    </div>
                @endif
            </article>
        @endforeach
    </section>

    {{-- Upcoming --}}
    <section class="space-y-3">
        <h2 class="text-lg font-semibold">Upcoming</h2>
        @forelse ($upcoming as $stream)
            <a href="{{ $stream->url() }}" target="_blank" rel="noopener"
               class="flex items-center gap-4 rounded-xl border border-stone-200 bg-white p-3 hover:border-stone-300">
                @if ($stream->thumbnail_url)
                    <img src="{{ $stream->thumbnail_url }}" alt="" class="h-14 w-24 rounded-md object-cover">
                @endif
                <div class="min-w-0 flex-1">
                    <p class="font-medium truncate">{{ $stream->title }}</p>
                    <p class="text-sm text-stone-500">{{ $stream->channel->displayName() }}</p>
                </div>
                <div class="text-right text-sm">
                    <p class="font-medium">{{ $stream->scheduledLabel($tz) }}</p>
                    <p class="text-stone-500">{{ $stream->scheduled_start_at->diffForHumans() }}</p>
                </div>
            </a>
        @empty
            <p class="text-sm text-stone-500">Nothing scheduled.</p>
        @endforelse
    </section>

    {{-- History --}}
    <section class="space-y-4">
        <div class="flex items-center justify-between">
            <h2 class="text-lg font-semibold">Viewers per day <span class="text-sm font-normal text-stone-500">last {{ $days }} days</span></h2>
            <div class="inline-flex rounded-lg border border-stone-200 bg-white p-0.5 text-sm" data-metric-toggle>
                <button type="button" data-metric="peak" class="rounded-md px-3 py-1">Peak</button>
                <button type="button" data-metric="average" class="rounded-md px-3 py-1">Average</button>
            </div>
        </div>

        <div class="rounded-xl border border-stone-200 bg-white p-4">
            @if ($hasHistory)
                <div class="h-72"><canvas id="history-chart" data-chart='@json($chart)'></canvas></div>
            @else
                <p class="py-16 text-center text-sm text-stone-500">History builds up as streams are recorded. Check back after the next live stream.</p>
            @endif
        </div>

        @if ($hasHistory)
            <div class="overflow-x-auto rounded-xl border border-stone-200 bg-white">
                <table class="w-full text-sm">
                    <thead class="bg-stone-50 text-left text-stone-500">
                        <tr>
                            <th class="px-4 py-2 font-medium">Day</th>
                            <th class="px-4 py-2 font-medium">Channel</th>
                            <th class="px-4 py-2 font-medium text-right">Peak</th>
                            <th class="px-4 py-2 font-medium text-right">Average</th>
                            <th class="px-4 py-2 font-medium text-right">Hours live</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-stone-100">
                        @foreach ($stats->flatten()->sortByDesc(fn ($s) => $s->date->getTimestamp()) as $stat)
                            <tr>
                                <td class="px-4 py-2">{{ $stat->date->format('D j M') }}</td>
                                <td class="px-4 py-2">{{ $channels->firstWhere('id', $stat->channelId)?->displayName() }}</td>
                                <td class="px-4 py-2 text-right tabular-nums">{{ number_format($stat->peakViewers) }}</td>
                                <td class="px-4 py-2 text-right tabular-nums">{{ number_format($stat->averageViewers) }}</td>
                                <td class="px-4 py-2 text-right tabular-nums">{{ number_format($stat->hoursLive, 1) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
</main>
</body>
</html>
