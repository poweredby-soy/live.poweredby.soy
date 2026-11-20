@php
    use Illuminate\Support\Number;

    // Stable order (not ranked by audience) so the board reads as one community, not a leaderboard.
    $liveChannels = $channels->filter(fn ($c) => $c->liveStream)->values();
    $offChannels = $channels->reject(fn ($c) => $c->liveStream)->values();
    $views30 = collect($totals)->sum('views');
    $short = fn (int $n) => Number::abbreviate($n, maxPrecision: 1);
    $communityDaily = collect($totals)->pluck('dailyViews')->reduce(
        fn ($sum, $days) => array_map(fn ($a, $b) => ($a ?? 0) + ($b ?? 0), $sum ?? array_fill(0, count($days), 0), $days),
    ) ?? [];
@endphp
<!DOCTYPE html>
<html lang="en" class="h-full bg-black">
<head>@include('designs._head', ['liveRefresh' => true])</head>
<body class="flex min-h-full flex-col bg-black pb-16 text-white antialiased lg:h-screen lg:overflow-hidden">

    {{-- Headline: everything here is the community's combined numbers --}}
    <header class="flex flex-wrap items-end justify-between gap-x-12 gap-y-6 px-10 pt-8 pb-5">
        <div>
            <p class="text-xs font-medium uppercase tracking-[0.35em] text-neutral-500">Watching vegan streams right now</p>
            <p class="mt-1 text-[clamp(4.5rem,11vw,10rem)] font-black leading-[0.85] tracking-tighter tabular-nums">{{ number_format($totalLive) }}</p>
        </div>

        <dl class="grid grid-cols-2 gap-x-10 gap-y-4 sm:grid-cols-5 sm:text-right">
            @foreach ([
                ['Live', $liveChannels->count().'<span class="text-neutral-600">/'.$channels->count().'</span>'],
                ['Peak today', number_format($today['peak'])],
                ['Streams today', $today['streams']],
                ['Hours live today', $today['hours']],
                ["Views, {$days}d", $short($views30)],
            ] as [$label, $value])
                <div>
                    <dd class="text-3xl font-black tabular-nums xl:text-4xl">{!! $value !!}</dd>
                    <dt class="mt-1 text-[10px] uppercase tracking-[0.25em] text-neutral-500">{{ $label }}</dt>
                </div>
            @endforeach
        </dl>
    </header>

    {{-- The community's combined views per day; no per-channel split on purpose --}}
    <div class="mx-10">
        <x-minibars :values="$communityDaily" color="#e5e5e5" class="h-10" />
        <div class="mt-1 flex justify-between text-[10px] uppercase tracking-[0.25em] text-neutral-600">
            <span>Views together, last {{ $days }} days</span><span>Today</span>
        </div>
    </div>

    {{-- Live channels: equal cards about the work, not the score --}}
    @if ($liveChannels->isNotEmpty())
        <main class="mt-6 grid min-h-0 flex-1 auto-rows-fr gap-px overflow-hidden border-y border-neutral-900 bg-neutral-900 grid-cols-[repeat(auto-fit,minmax(18rem,1fr))]">
            @foreach ($liveChannels as $channel)
                @php $live = $channel->liveStream; @endphp
                <a href="{{ $live->url() }}" target="_blank" rel="noopener" class="group flex min-h-0 flex-col gap-4 bg-black px-8 py-6">
                    <div class="flex items-center gap-3">
                        <img src="{{ $channel->thumbnail_url }}" alt="" class="size-10 rounded-full" style="box-shadow: 0 0 0 2px #000, 0 0 0 4px {{ $channel->color }}">
                        <div class="min-w-0 flex-1">
                            <h2 class="truncate text-lg font-bold">{{ $channel->displayName() }}</h2>
                            <p class="text-[11px] uppercase tracking-widest text-red-500">
                                <span class="inline-block size-1.5 animate-pulse rounded-full bg-red-500 align-middle"></span>
                                Live for {{ $live->durationLabel() }}
                            </p>
                        </div>
                    </div>

                    <div class="relative min-h-24 flex-1 overflow-hidden rounded-md bg-neutral-900">
                        @if ($live->thumbnail_url)
                            <img src="{{ str_replace('mqdefault', 'hqdefault', $live->thumbnail_url) }}" alt="" class="absolute inset-0 size-full object-cover opacity-90 transition group-hover:opacity-100">
                        @endif
                    </div>

                    <div>
                        <p class="line-clamp-2 text-base font-medium leading-snug text-neutral-200 group-hover:text-white">{{ $live->title }}</p>
                        <p class="mt-1.5 text-xs tabular-nums text-neutral-500">
                            Since {{ $live->started_at->setTimezone($tz)->format('H:i') }}
                            @if ($live->viewers !== null) · {{ number_format($live->viewers) }} watching @endif
                        </p>
                    </div>
                </a>
            @endforeach
        </main>
    @else
        <main class="mt-6 flex min-h-0 flex-1 items-center justify-center border-y border-neutral-900 py-24">
            <p class="text-[clamp(2.5rem,6vw,5rem)] font-black tracking-tighter text-neutral-800">Nobody's live right now</p>
        </main>
    @endif

    {{-- Offline channels and the schedule --}}
    <section class="grid shrink-0 gap-px bg-neutral-900 lg:grid-cols-[1fr_22rem]">
        <div class="grid gap-px bg-neutral-900 grid-cols-[repeat(auto-fit,minmax(16rem,1fr))]">
            @forelse ($offChannels as $channel)
                @php $last = $channel->lastStream; $next = $channel->nextStream; @endphp
                <a href="{{ ($next ?? $last)?->url() ?? $channel->url() }}" target="_blank" rel="noopener" class="flex items-center gap-3 bg-black px-8 py-4 hover:bg-neutral-950">
                    <img src="{{ $channel->thumbnail_url }}" alt="" class="size-9 rounded-full" style="box-shadow: 0 0 0 2px #000, 0 0 0 3px {{ $channel->color }}66">
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-sm font-semibold text-neutral-300">{{ $channel->displayName() }}</p>
                        <p class="truncate text-xs text-neutral-500">
                            @if ($next)
                                <span class="text-neutral-200">Next {{ $next->scheduledLabel($tz) }}</span> · {{ $next->title }}
                            @elseif ($last)
                                {{ $last->ended_at->diffForHumans() }} · {{ $last->title }}
                            @else
                                Offline
                            @endif
                        </p>
                    </div>
                </a>
            @empty
                <div class="flex items-center bg-black px-8 py-4 text-sm text-neutral-400">Everyone's live.</div>
            @endforelse
        </div>

        <div class="space-y-2 bg-black px-8 py-4">
            <h2 class="text-[10px] font-semibold uppercase tracking-[0.3em] text-neutral-500">Upcoming</h2>
            @forelse ($upcoming->take(4) as $stream)
                <a href="{{ $stream->url() }}" target="_blank" rel="noopener" class="flex gap-3 text-sm hover:text-white">
                    <span class="w-24 shrink-0 font-semibold tabular-nums text-neutral-200">{{ $stream->scheduledLabel($tz) }}</span>
                    <span class="min-w-0 truncate text-neutral-400">{{ $stream->channel->displayName() }}</span>
                </a>
            @empty
                <p class="text-sm text-neutral-600">Nothing scheduled.</p>
            @endforelse
            <p class="pt-2 text-[10px] uppercase tracking-[0.3em] text-neutral-700">Updated {{ now($tz)->format('H:i') }}</p>
        </div>
    </section>

@include('designs._switcher')
@include('designs._live-refresh')
</body>
</html>
