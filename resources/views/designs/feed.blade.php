@php
    use Illuminate\Support\Number;

    $liveChannels = $channels->filter(fn ($c) => $c->liveStream);
@endphp
<!DOCTYPE html>
<html lang="en" class="h-full">
<head>@include('designs._head')</head>
<body class="min-h-full bg-neutral-50 text-neutral-900 antialiased">
<main class="mx-auto max-w-xl px-4 pt-6 pb-28 space-y-8">

    <header class="flex items-baseline justify-between border-b border-neutral-200 pb-3">
        <h1 class="text-base font-semibold tracking-tight">Vegan streams</h1>
        <p class="text-xs tabular-nums text-neutral-500">
            {{ $liveChannels->count() }} of {{ $channels->count() }} live · {{ now($tz)->format('H:i') }}
        </p>
    </header>

    {{-- Channel row --}}
    <section class="-mx-4 flex gap-4 overflow-x-auto px-4 [scrollbar-width:none]">
        @foreach ($channels as $channel)
            @php $live = $channel->liveStream; @endphp
            <a href="{{ ($live ?? $channel->nextStream)?->url() ?? $channel->url() }}" target="_blank" rel="noopener" class="flex w-16 shrink-0 flex-col items-center gap-1.5">
                <img src="{{ $channel->thumbnail_url }}" alt=""
                     @class(['size-14 rounded-full object-cover', 'ring-2 ring-red-600 ring-offset-2 ring-offset-neutral-50' => $live, 'opacity-50 grayscale' => ! $live])>
                <span @class(['w-full truncate text-center text-[11px]', 'font-semibold text-neutral-900' => $live, 'text-neutral-500' => ! $live])>
                    {{ $channel->displayName() }}
                </span>
            </a>
        @endforeach
    </section>

    {{-- Live now --}}
    @if ($liveChannels->isNotEmpty())
        <section class="space-y-3">
            <h2 class="flex items-baseline justify-between text-xs font-semibold uppercase tracking-wider text-neutral-500">
                <span>Live now</span>
                <span class="tabular-nums">{{ number_format($totalLive) }} watching</span>
            </h2>
            @foreach ($liveChannels as $channel)
                @php $live = $channel->liveStream; @endphp
                <a href="{{ $live->url() }}" target="_blank" rel="noopener" class="block overflow-hidden rounded-lg border border-neutral-200 bg-white hover:border-neutral-300">
                    <div class="relative aspect-video bg-neutral-900">
                        @if ($live->thumbnail_url)
                            {{-- hqdefault is 4:3 with letterboxing; object-cover crops the bars off. --}}
                            <img src="{{ str_replace('mqdefault', 'hqdefault', $live->thumbnail_url) }}" alt="" class="size-full object-cover">
                        @endif
                        <span class="absolute left-2 top-2 rounded bg-red-600 px-1.5 py-0.5 text-[11px] font-semibold uppercase text-white">Live</span>
                        <span class="absolute right-2 top-2 rounded bg-black/70 px-1.5 py-0.5 text-[11px] font-medium tabular-nums text-white">
                            {{ $live->viewers !== null ? number_format($live->viewers).' watching' : 'count hidden' }}
                        </span>
                        <span class="absolute bottom-2 right-2 rounded bg-black/70 px-1.5 py-0.5 text-[11px] tabular-nums text-white">{{ $live->durationLabel() }}</span>
                    </div>
                    <div class="flex items-center gap-3 p-3">
                        <img src="{{ $channel->thumbnail_url }}" alt="" class="size-8 rounded-full">
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-medium">{{ $live->title }}</p>
                            <p class="text-xs text-neutral-500">{{ $channel->displayName() }} · peak {{ number_format($live->peak_viewers ?? 0) }}</p>
                        </div>
                        <x-sparkline :values="$sparklines[$channel->id] ?? []" :color="$channel->color" :fill="false" class="h-6 !w-16 shrink-0" />
                    </div>
                </a>
            @endforeach
        </section>
    @endif

    {{-- Upcoming --}}
    <section class="space-y-3">
        <h2 class="text-xs font-semibold uppercase tracking-wider text-neutral-500">Upcoming</h2>
        @forelse ($upcoming as $stream)
            <a href="{{ $stream->url() }}" target="_blank" rel="noopener" class="flex items-center gap-3 rounded-lg border border-neutral-200 bg-white p-3 hover:border-neutral-300">
                <div class="w-14 shrink-0 text-center">
                    <p class="text-[10px] font-semibold uppercase text-neutral-500">{{ $stream->scheduled_start_at->setTimezone($tz)->format('D') }}</p>
                    <p class="text-sm font-semibold tabular-nums">{{ $stream->scheduled_start_at->setTimezone($tz)->format('H:i') }}</p>
                </div>
                <div class="min-w-0 border-l border-neutral-200 pl-3">
                    <p class="truncate text-sm font-medium">{{ $stream->title }}</p>
                    <p class="text-xs text-neutral-500">{{ $stream->channel->displayName() }} · {{ $stream->scheduled_start_at->diffForHumans() }}</p>
                </div>
            </a>
        @empty
            <p class="rounded-lg border border-dashed border-neutral-300 p-4 text-center text-sm text-neutral-500">Nothing scheduled.</p>
        @endforelse
    </section>

    {{-- History --}}
    <section class="space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="text-xs font-semibold uppercase tracking-wider text-neutral-500">Last {{ $days }} days</h2>
            <x-chart-controls />
        </div>
        <div class="rounded-lg border border-neutral-200 bg-white p-3">
            <div class="h-56">
                @if ($hasHistory)
                    <canvas id="history-chart" data-chart='@json($chart)'></canvas>
                @else
                    <p class="pt-20 text-center text-sm text-neutral-500">No history yet.</p>
                @endif
            </div>
        </div>
        @include('designs._metric-caption', ['class' => 'text-xs text-neutral-500'])
    </section>

    {{-- Recent --}}
    <section class="space-y-3">
        <h2 class="text-xs font-semibold uppercase tracking-wider text-neutral-500">Recent</h2>
        <div class="divide-y divide-neutral-200 overflow-hidden rounded-lg border border-neutral-200 bg-white">
            @foreach ($recent as $stream)
                <a href="{{ $stream->url() }}" target="_blank" rel="noopener" class="flex items-center gap-3 p-2.5 hover:bg-neutral-50">
                    @if ($stream->thumbnail_url)
                        <img src="{{ $stream->thumbnail_url }}" alt="" class="h-10 w-16 shrink-0 rounded object-cover">
                    @endif
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-sm">{{ $stream->title }}</p>
                        <p class="text-xs text-neutral-500">
                            {{ $stream->channel->displayName() }} · {{ $stream->started_at->diffForHumans() }} · {{ $stream->durationLabel() }}
                        </p>
                    </div>
                    @if ($stream->total_views !== null)
                        <span class="shrink-0 text-xs tabular-nums text-neutral-500">{{ Number::abbreviate($stream->total_views, maxPrecision: 1) }}</span>
                    @endif
                </a>
            @endforeach
        </div>
    </section>
</main>
@include('designs._switcher')
</body>
</html>
