@php $liveCount = $channels->filter(fn ($c) => $c->liveStream)->count(); @endphp
<!DOCTYPE html>
<html lang="en" class="h-full bg-black">
<head>@include('designs._head')</head>
<body class="flex min-h-full flex-col bg-black text-white antialiased">

    {{-- Combined total --}}
    <header class="flex items-end justify-between gap-8 px-10 pt-10 pb-6">
        <div>
            <p class="text-sm font-medium uppercase tracking-[0.35em] text-neutral-500">Watching vegan streams right now</p>
            <p class="mt-2 text-[clamp(5rem,14vw,12rem)] font-black leading-[0.85] tracking-tighter tabular-nums">
                {{ number_format($totalLive) }}
            </p>
        </div>
        <div class="pb-3 text-right">
            <p class="text-6xl font-black tabular-nums">{{ $liveCount }}<span class="text-neutral-600">/{{ $channels->count() }}</span></p>
            <p class="text-sm uppercase tracking-[0.3em] text-neutral-500">live</p>
        </div>
    </header>

    {{-- Share of total as one bar --}}
    @if ($totalLive > 0)
        <div class="mx-10 flex h-3 overflow-hidden rounded-full bg-neutral-900">
            @foreach ($channels as $channel)
                @if ($channel->liveStream?->viewers)
                    <div style="width: {{ $channel->liveStream->viewers / $totalLive * 100 }}%; background: {{ $channel->color }}"></div>
                @endif
            @endforeach
        </div>
    @endif

    @php
        $liveChannels = $channels->filter(fn ($c) => $c->liveStream);
        $offChannels = $channels->reject(fn ($c) => $c->liveStream);
    @endphp

    {{-- Live channels get a column each; columns wrap as more go live --}}
    @if ($liveChannels->isNotEmpty())
        <main class="mt-8 grid flex-1 gap-px bg-neutral-900 grid-cols-[repeat(auto-fit,minmax(19rem,1fr))]">
            @foreach ($liveChannels as $channel)
                @php $live = $channel->liveStream; @endphp
                <section class="flex flex-col justify-between bg-black p-8">
                    <div class="flex items-center gap-4">
                        <img src="{{ $channel->thumbnail_url }}" alt="" class="size-12 rounded-full">
                        <div class="min-w-0">
                            <h2 class="truncate text-xl font-bold">{{ $channel->displayName() }}</h2>
                            <p class="text-xs uppercase tracking-widest text-red-500">● Live · {{ $live->durationLabel() }}</p>
                        </div>
                    </div>
                    <div class="py-8">
                        <p class="text-[clamp(3.5rem,7vw,8rem)] font-black leading-none tracking-tighter tabular-nums" style="color: {{ $channel->color }}">
                            {{ $live->viewers !== null ? number_format($live->viewers) : '—' }}
                        </p>
                        <x-sparkline :values="$sparklines[$channel->id] ?? []" :color="$channel->color" class="mt-6 h-16" />
                        <p class="mt-2 text-xs uppercase tracking-widest text-neutral-600">Peak {{ number_format($live->peak_viewers ?? 0) }} this stream</p>
                    </div>
                    <a href="{{ $live->url() }}" target="_blank" rel="noopener" class="line-clamp-2 text-base text-neutral-400 hover:text-white">{{ $live->title }}</a>
                </section>
            @endforeach
        </main>
    @else
        <main class="mt-8 flex flex-1 items-center justify-center border-y border-neutral-900">
            <p class="text-[clamp(3rem,8vw,7rem)] font-black tracking-tighter text-neutral-800">Nobody's live</p>
        </main>
    @endif

    {{-- Everyone offline, compact --}}
    @if ($offChannels->isNotEmpty())
        <section class="grid gap-px border-t border-neutral-900 bg-neutral-900 grid-cols-[repeat(auto-fill,minmax(15rem,1fr))]">
            @foreach ($offChannels as $channel)
                <div class="flex items-center gap-3 bg-black px-8 py-4 opacity-60 hover:opacity-100">
                    <img src="{{ $channel->thumbnail_url }}" alt="" class="size-8 rounded-full grayscale">
                    <div class="min-w-0">
                        <p class="truncate text-sm font-semibold">{{ $channel->displayName() }}</p>
                        <p class="truncate text-xs uppercase tracking-wider text-neutral-500">
                            @if ($next = $channel->nextStream)
                                Next · {{ $next->scheduledLabel($tz) }}
                            @elseif ($last = $channel->lastStream)
                                Last live {{ $last->ended_at->diffForHumans() }}
                            @else
                                Offline
                            @endif
                        </p>
                    </div>
                </div>
            @endforeach
        </section>
    @endif

    <footer class="flex justify-between px-10 py-4 pb-20 text-xs uppercase tracking-[0.3em] text-neutral-600">
        <span>Vegan streams</span>
        <span>{{ now($tz)->format('H:i') }}</span>
    </footer>

@include('designs._switcher')
</body>
</html>
