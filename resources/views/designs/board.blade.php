@php
    use Illuminate\Support\Number;

    $liveChannels = $channels->filter(fn ($c) => $c->liveStream);
    $offChannels = $channels->reject(fn ($c) => $c->liveStream);
    $views30 = collect($totals)->sum('views');
@endphp
<!DOCTYPE html>
<html lang="en" class="h-full bg-black">
<head>@include('designs._head')</head>
<body class="min-h-full bg-black text-white antialiased">

    {{-- Headline numbers --}}
    <header class="grid gap-8 px-10 pt-10 pb-6 md:grid-cols-[1fr_auto_auto] md:items-end">
        <div>
            <p class="text-sm font-medium uppercase tracking-[0.35em] text-neutral-500">Watching right now</p>
            <p class="mt-2 text-[clamp(5rem,13vw,11rem)] font-black leading-[0.85] tracking-tighter tabular-nums">{{ number_format($totalLive) }}</p>
        </div>
        <div class="md:text-right">
            <p class="text-5xl font-black tabular-nums">{{ $liveChannels->count() }}<span class="text-neutral-600">/{{ $channels->count() }}</span></p>
            <p class="text-xs uppercase tracking-[0.3em] text-neutral-500">live now</p>
        </div>
        <div class="md:text-right">
            <p class="text-5xl font-black tabular-nums">{{ Number::abbreviate($views30, maxPrecision: 1) }}</p>
            <p class="text-xs uppercase tracking-[0.3em] text-neutral-500">views, {{ $days }} days</p>
        </div>
    </header>

    {{-- Share of the live audience --}}
    @if ($totalLive > 0)
        <div class="mx-10 flex h-2 overflow-hidden rounded-full bg-neutral-900">
            @foreach ($liveChannels as $channel)
                @if ($channel->liveStream->viewers)
                    <div title="{{ $channel->displayName() }}" style="width: {{ $channel->liveStream->viewers / $totalLive * 100 }}%; background: {{ $channel->color }}"></div>
                @endif
            @endforeach
        </div>
    @endif

    {{-- Live channels: a column each --}}
    @if ($liveChannels->isNotEmpty())
        <main class="mt-8 grid gap-px border-y border-neutral-900 bg-neutral-900 grid-cols-[repeat(auto-fit,minmax(19rem,1fr))]">
            @foreach ($liveChannels as $channel)
                @php $live = $channel->liveStream; @endphp
                <section class="flex flex-col bg-black p-8">
                    <div class="flex items-center gap-4">
                        <img src="{{ $channel->thumbnail_url }}" alt="" class="size-12 rounded-full">
                        <div class="min-w-0">
                            <h2 class="truncate text-xl font-bold">{{ $channel->displayName() }}</h2>
                            <p class="text-xs uppercase tracking-widest text-red-500">● Live · since {{ $live->started_at->setTimezone($tz)->format('H:i') }} · {{ $live->durationLabel() }}</p>
                        </div>
                    </div>

                    <p class="mt-8 text-[clamp(3.5rem,7vw,7.5rem)] font-black leading-none tracking-tighter tabular-nums" style="color: {{ $channel->color }}">
                        {{ $live->viewers !== null ? number_format($live->viewers) : '—' }}
                    </p>
                    <x-sparkline :values="$sparklines[$channel->id] ?? []" :color="$channel->color" class="mt-5 h-14" />

                    <dl class="mt-6 grid grid-cols-3 gap-4 border-t border-neutral-900 pt-4 text-sm">
                        <div>
                            <dt class="text-[11px] uppercase tracking-widest text-neutral-500">Peak</dt>
                            <dd class="font-bold tabular-nums">{{ number_format($live->peak_viewers ?? 0) }}</dd>
                        </div>
                        <div>
                            <dt class="text-[11px] uppercase tracking-widest text-neutral-500">Views</dt>
                            <dd class="font-bold tabular-nums">{{ $live->total_views !== null ? Number::abbreviate($live->total_views, maxPrecision: 1) : '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-[11px] uppercase tracking-widest text-neutral-500">{{ $days }}d views</dt>
                            <dd class="font-bold tabular-nums">{{ Number::abbreviate($totals[$channel->id]['views'], maxPrecision: 1) }}</dd>
                        </div>
                    </dl>

                    <a href="{{ $live->url() }}" target="_blank" rel="noopener" class="mt-6 line-clamp-2 text-base text-neutral-400 hover:text-white">{{ $live->title }}</a>
                </section>
            @endforeach
        </main>
    @else
        <main class="mt-8 flex items-center justify-center border-y border-neutral-900 py-24">
            <p class="text-[clamp(3rem,8vw,7rem)] font-black tracking-tighter text-neutral-800">Nobody's live</p>
        </main>
    @endif

    {{-- Offline channels --}}
    @if ($offChannels->isNotEmpty())
        <section class="grid gap-px border-b border-neutral-900 bg-neutral-900 grid-cols-[repeat(auto-fit,minmax(17rem,1fr))]">
            @foreach ($offChannels as $channel)
                <div class="flex items-center gap-3 bg-black px-8 py-4">
                    <img src="{{ $channel->thumbnail_url }}" alt="" class="size-9 rounded-full opacity-70 grayscale">
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-sm font-semibold text-neutral-300">{{ $channel->displayName() }}</p>
                        <p class="truncate text-xs text-neutral-500">
                            @if ($next = $channel->nextStream)
                                <span class="text-neutral-300">Next {{ $next->scheduledLabel($tz) }}</span>
                            @elseif ($last = $channel->lastStream)
                                Last live {{ $last->ended_at->diffForHumans() }}
                            @else
                                Offline
                            @endif
                        </p>
                    </div>
                    <div class="text-right">
                        <p class="text-sm font-bold tabular-nums text-neutral-300">{{ Number::abbreviate($totals[$channel->id]['views'], maxPrecision: 1) }}</p>
                        <p class="text-[10px] uppercase tracking-widest text-neutral-600">{{ $totals[$channel->id]['streams'] }} streams · {{ $days }}d</p>
                    </div>
                </div>
            @endforeach
        </section>
    @endif

    {{-- History, upcoming, recent --}}
    <section class="grid gap-px bg-neutral-900 lg:grid-cols-3">
        <div class="space-y-4 bg-black p-8 lg:col-span-2">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="text-xs font-semibold uppercase tracking-[0.3em] text-neutral-500">Last {{ $days }} days</h2>
                <x-chart-controls :dark="true" />
            </div>
            <div class="h-64">
                @if ($hasHistory)
                    <canvas id="history-chart" data-chart='@json($chart)' data-text-color="#737373" data-grid-color="rgba(255,255,255,0.06)"></canvas>
                @endif
            </div>
            @include('designs._metric-caption', ['class' => 'text-xs text-neutral-600'])
        </div>

        <div class="space-y-8 bg-black p-8">
            <div class="space-y-3">
                <h2 class="text-xs font-semibold uppercase tracking-[0.3em] text-neutral-500">Upcoming</h2>
                @forelse ($upcoming as $stream)
                    <a href="{{ $stream->url() }}" target="_blank" rel="noopener" class="flex gap-3 text-sm hover:text-white">
                        <span class="w-28 shrink-0 font-semibold tabular-nums text-neutral-300">{{ $stream->scheduledLabel($tz) }}</span>
                        <span class="min-w-0 truncate text-neutral-400"><span class="text-neutral-200">{{ $stream->channel->displayName() }}</span> · {{ $stream->title }}</span>
                    </a>
                @empty
                    <p class="text-sm text-neutral-600">Nothing scheduled.</p>
                @endforelse
            </div>

            <div class="space-y-3">
                <h2 class="text-xs font-semibold uppercase tracking-[0.3em] text-neutral-500">Recent</h2>
                @foreach ($recent->take(8) as $stream)
                    <a href="{{ $stream->url() }}" target="_blank" rel="noopener" class="flex items-baseline gap-3 text-sm hover:text-white">
                        <span class="size-2 shrink-0 rounded-full" style="background: {{ $channels->firstWhere('id', $stream->channel_id)?->color }}"></span>
                        <span class="min-w-0 flex-1 truncate text-neutral-400">{{ $stream->title }}</span>
                        <span class="shrink-0 text-xs tabular-nums text-neutral-500">{{ $stream->total_views !== null ? Number::abbreviate($stream->total_views, maxPrecision: 1) : '' }}</span>
                    </a>
                @endforeach
            </div>
        </div>
    </section>

    <footer class="flex justify-between px-10 py-4 pb-20 text-xs uppercase tracking-[0.3em] text-neutral-600">
        <span>Vegan streams</span>
        <span>{{ now($tz)->format('H:i') }}</span>
    </footer>

@include('designs._switcher')
</body>
</html>
