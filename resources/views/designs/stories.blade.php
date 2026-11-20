<!DOCTYPE html>
<html lang="en" class="h-full">
<head>@include('designs._head')</head>
<body class="min-h-full bg-gradient-to-b from-emerald-50 via-white to-white text-neutral-900 antialiased">
<main class="mx-auto max-w-md px-4 pt-6 pb-28 space-y-7">

    <header class="flex items-center justify-between">
        <h1 class="text-xl font-extrabold tracking-tight">🌱 vegan streams</h1>
        <span class="rounded-full bg-white px-3 py-1 text-xs font-semibold text-neutral-500 shadow-sm">{{ now($tz)->format('H:i') }}</span>
    </header>

    {{-- Story rings --}}
    <section class="-mx-4 flex gap-3 overflow-x-auto px-4 pb-1 [scrollbar-width:none]">
        @foreach ($channels as $channel)
            @php($live = $channel->liveStream)
            <a href="{{ ($live ?? $channel->nextStream)?->url() ?? $channel->url() }}" target="_blank" rel="noopener" class="flex w-24 shrink-0 flex-col items-center gap-1.5">
                <span @class([
                    'relative rounded-full p-[3px]',
                    'bg-gradient-to-tr from-amber-400 via-rose-500 to-fuchsia-600' => $live,
                    'bg-neutral-200' => ! $live,
                ])>
                    <img src="{{ $channel->thumbnail_url }}" alt="" class="size-20 rounded-full border-[3px] border-white object-cover">
                    @if ($live)
                        <span class="absolute -bottom-1.5 left-1/2 -translate-x-1/2 rounded-md border-2 border-white bg-rose-600 px-1.5 text-[10px] font-bold tracking-wide text-white">LIVE</span>
                    @endif
                </span>
                <span class="mt-1 w-full truncate text-center text-xs font-medium">{{ $channel->displayName() }}</span>
            </a>
        @endforeach
    </section>

    {{-- Live now --}}
    @php($liveChannels = $channels->filter(fn ($c) => $c->liveStream))
    @if ($liveChannels->isNotEmpty())
        <section class="space-y-4">
            <h2 class="text-sm font-bold text-neutral-500">Live now · {{ number_format($totalLive) }} watching</h2>
            @foreach ($liveChannels as $channel)
                @php($live = $channel->liveStream)
                <a href="{{ $live->url() }}" target="_blank" rel="noopener" class="block overflow-hidden rounded-3xl bg-white shadow-lg shadow-emerald-900/5 ring-1 ring-black/5">
                    <div class="relative aspect-video bg-neutral-200">
                        @if ($live->thumbnail_url)
                            {{-- hqdefault is 4:3 with letterboxing; object-cover crops the bars off. --}}
                            <img src="{{ str_replace('mqdefault', 'hqdefault', $live->thumbnail_url) }}" alt="" class="size-full object-cover">
                        @endif
                        <div class="absolute inset-x-0 bottom-0 h-1/2 bg-gradient-to-t from-black/60"></div>
                        <span class="absolute left-3 top-3 rounded-md bg-rose-600 px-2 py-0.5 text-xs font-bold text-white">● LIVE</span>
                        <span class="absolute right-3 top-3 rounded-md bg-black/60 px-2 py-0.5 text-xs font-semibold text-white backdrop-blur">
                            👀 {{ $live->viewers !== null ? number_format($live->viewers) : 'hidden' }}
                        </span>
                        <span class="absolute bottom-3 right-3 text-xs font-medium text-white/90">{{ $live->durationLabel() }}</span>
                        <x-sparkline :values="$sparklines[$channel->id] ?? []" color="#ffffff" :fill="false" class="absolute bottom-3 left-3 h-6 !w-24 opacity-80" />
                    </div>
                    <div class="flex gap-3 p-4">
                        <img src="{{ $channel->thumbnail_url }}" alt="" class="size-9 rounded-full">
                        <div class="min-w-0">
                            <p class="line-clamp-2 font-semibold leading-snug">{{ $live->title }}</p>
                            <p class="text-sm text-neutral-500">{{ $channel->displayName() }}</p>
                        </div>
                    </div>
                </a>
            @endforeach
        </section>
    @endif

    {{-- Coming up --}}
    <section class="space-y-3">
        <h2 class="text-sm font-bold text-neutral-500">Coming up</h2>
        @forelse ($upcoming as $stream)
            <a href="{{ $stream->url() }}" target="_blank" rel="noopener" class="flex items-center gap-3 rounded-2xl bg-white p-3 shadow-sm ring-1 ring-black/5">
                <div class="flex size-12 shrink-0 flex-col items-center justify-center rounded-xl bg-emerald-100 text-emerald-800">
                    <span class="text-[10px] font-bold uppercase leading-none">{{ $stream->scheduled_start_at->setTimezone($tz)->format('D') }}</span>
                    <span class="text-sm font-extrabold leading-tight">{{ $stream->scheduled_start_at->setTimezone($tz)->format('H:i') }}</span>
                </div>
                <div class="min-w-0">
                    <p class="truncate font-semibold">{{ $stream->title }}</p>
                    <p class="text-sm text-neutral-500">{{ $stream->channel->displayName() }} · {{ $stream->scheduled_start_at->diffForHumans() }}</p>
                </div>
            </a>
        @empty
            <p class="rounded-2xl bg-white p-4 text-center text-sm text-neutral-400 shadow-sm ring-1 ring-black/5">Nothing scheduled yet 🌿</p>
        @endforelse
    </section>

    {{-- Daily chart --}}
    <section class="space-y-3">
        <div class="flex items-center justify-between">
            <h2 class="text-sm font-bold text-neutral-500">Per day</h2>
            <div class="inline-flex rounded-full bg-neutral-100 p-0.5 text-xs font-semibold" data-metric-toggle>
                <button type="button" data-metric="views" class="rounded-full px-3 py-1">Views</button>
                <button type="button" data-metric="peak" class="rounded-full px-3 py-1">Peak</button>
                <button type="button" data-metric="average" class="rounded-full px-3 py-1">Avg</button>
            </div>
        </div>
        <div class="h-48 rounded-3xl bg-white p-3 shadow-sm ring-1 ring-black/5">
            @if ($hasHistory)
                <canvas id="history-chart" data-chart='@json($chart)'></canvas>
            @else
                <p class="pt-16 text-center text-sm text-neutral-400">Builds up as streams happen.</p>
            @endif
        </div>
        @include('designs._metric-caption', ['class' => 'px-1 text-xs text-neutral-400'])
    </section>

    {{-- Recent --}}
    <section class="space-y-3">
        <h2 class="text-sm font-bold text-neutral-500">Recently</h2>
        <div class="divide-y divide-neutral-100 overflow-hidden rounded-3xl bg-white shadow-sm ring-1 ring-black/5">
            @foreach ($recent as $stream)
                <a href="{{ $stream->url() }}" target="_blank" rel="noopener" class="flex items-center gap-3 p-3 hover:bg-neutral-50">
                    @if ($stream->thumbnail_url)
                        <img src="{{ $stream->thumbnail_url }}" alt="" class="h-12 w-20 shrink-0 rounded-lg object-cover">
                    @endif
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-sm font-medium">{{ $stream->title }}</p>
                        <p class="text-xs text-neutral-500">
                            {{ $stream->channel->displayName() }} · {{ $stream->started_at->diffForHumans() }} · {{ $stream->durationLabel() }}
                        </p>
                    </div>
                    @if ($stream->total_views !== null)
                        <span class="shrink-0 text-xs font-semibold text-neutral-400">{{ \Illuminate\Support\Number::abbreviate($stream->total_views, maxPrecision: 1) }} views</span>
                    @endif
                </a>
            @endforeach
        </div>
    </section>
</main>
@include('designs._switcher')
</body>
</html>
