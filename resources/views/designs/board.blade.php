@php($liveCount = $channels->filter(fn ($c) => $c->liveStream)->count())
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

    {{-- One column per channel --}}
    <main class="grid flex-1 grid-cols-1 gap-px bg-neutral-900 mt-8 md:grid-cols-3">
        @foreach ($channels as $channel)
            @php($live = $channel->liveStream)
            <section @class(['flex flex-col justify-between bg-black p-10', 'opacity-35' => ! $live])>
                <div class="flex items-center gap-4">
                    <img src="{{ $channel->thumbnail_url }}" alt="" class="size-14 rounded-full grayscale-[30%]">
                    <div class="min-w-0">
                        <h2 class="truncate text-2xl font-bold">{{ $channel->displayName() }}</h2>
                        <p class="text-sm uppercase tracking-widest" style="color: {{ $live ? '#ef4444' : '#737373' }}">
                            {{ $live ? '● Live · '.$live->durationLabel() : 'Offline' }}
                        </p>
                    </div>
                </div>

                <div class="py-10">
                    @if ($live)
                        <p class="text-[clamp(4rem,9vw,9rem)] font-black leading-none tracking-tighter tabular-nums" style="color: {{ $channel->color }}">
                            {{ $live->viewers !== null ? number_format($live->viewers) : '—' }}
                        </p>
                        <x-sparkline :values="$sparklines[$channel->id] ?? []" :color="$channel->color" class="mt-6 h-20" />
                        <p class="mt-2 text-xs uppercase tracking-widest text-neutral-600">
                            Peak {{ number_format($live->peak_viewers ?? 0) }} this stream
                        </p>
                    @elseif ($next = $channel->nextStream)
                        <p class="text-sm uppercase tracking-widest text-neutral-500">Next</p>
                        <p class="text-5xl font-black tracking-tight">{{ $next->scheduledLabel($tz) }}</p>
                    @else
                        <p class="text-[clamp(4rem,9vw,9rem)] font-black leading-none tracking-tighter text-neutral-800">0</p>
                        @if ($last = $channel->lastStream)
                            <p class="mt-6 text-sm uppercase tracking-widest text-neutral-500">Last live {{ $last->ended_at->diffForHumans() }}</p>
                        @endif
                    @endif
                </div>

                <a href="{{ ($live ?? $channel->nextStream)?->url() ?? $channel->url() }}" target="_blank" rel="noopener"
                   class="line-clamp-2 text-lg text-neutral-400 hover:text-white">
                    {{ ($live ?? $channel->nextStream)?->title ?? $channel->handle }}
                </a>
            </section>
        @endforeach
    </main>

    <footer class="flex justify-between px-10 py-4 pb-20 text-xs uppercase tracking-[0.3em] text-neutral-600">
        <span>Vegan streams</span>
        <span>{{ now($tz)->format('H:i') }}</span>
    </footer>

@include('designs._switcher')
</body>
</html>
