@php
    use Illuminate\Support\Number;

    $liveChannels = $channels->filter(fn ($c) => $c->liveStream)->values();
    // Soonest scheduled stream first, then the most recently streamed, then channels with no streams.
    $offChannels = $channels->reject(fn ($c) => $c->liveStream)
        ->sort(fn ($a, $b) => [$a->nextStream === null, $a->nextStream?->scheduled_start_at, $b->lastStream?->ended_at]
            <=> [$b->nextStream === null, $b->nextStream?->scheduled_start_at, $a->lastStream?->ended_at])
        ->values();
    $streamsPerWeek = $year->together('streams');
    $short = fn (int|float $n) => Number::abbreviate($n, maxPrecision: 1);
    // "1.9× as many" reads better than "+90%"; small gains read better as a percentage.
    $growthLabel = fn (float $m) => $m >= 1.5 ? rtrim(rtrim(number_format($m, 1), '0'), '.').'×' : '+'.round(($m - 1) * 100).'%';
@endphp
<!DOCTYPE html>
<html lang="en" class="h-full bg-black">
<head>@include('_head')</head>
<body class="flex min-h-full flex-col bg-black text-white antialiased lg:h-screen lg:overflow-hidden"
      data-last-sync="{{ $lastSync?->getTimestamp() }}">

    {{-- Right now: the community's combined numbers --}}
    <header class="flex flex-wrap items-end justify-between gap-x-12 gap-y-6 px-10 pt-8 pb-5">
        <div>
            <p class="text-xs font-medium uppercase tracking-[0.35em] text-neutral-500">Watching vegan streams right now</p>
            <p class="mt-1 text-[clamp(4.5rem,10vw,9rem)] font-black leading-[0.85] tracking-tighter tabular-nums" data-count="total">{{ number_format($totalLive) }}</p>
        </div>

        <dl class="grid grid-cols-2 gap-x-10 gap-y-4 sm:grid-cols-4 sm:text-right">
            @foreach ([
                ['Live', $liveChannels->count().'<span class="text-neutral-600">/'.$channels->count().'</span>', null],
                ['Peak today', number_format($today['peak']), 'peak-today'],
                ['Streams today', $today['streams'], null],
                ['Hours live today', $today['hours'], null],
            ] as [$label, $value, $key])
                <div>
                    <dd class="text-3xl font-black tabular-nums xl:text-4xl" @if ($key) data-count="{{ $key }}" @endif>{!! $value !!}</dd>
                    <dt class="mt-1 text-[10px] uppercase tracking-[0.25em] text-neutral-500">{{ $label }}</dt>
                </div>
            @endforeach
        </dl>
    </header>

    {{-- This year: growth, all channels together --}}
    <section class="mx-10 grid gap-x-10 gap-y-5 border-t border-neutral-900 pt-5 lg:grid-cols-[1fr_auto]">
        <div class="min-w-0">
            <x-minibars :values="$streamsPerWeek" color="#a3e635" class="h-14" />
            <div class="mt-1.5 flex justify-between text-[10px] uppercase tracking-[0.25em] text-neutral-500">
                <span>Streams together, every week since {{ $growth->since }}</span>
                <span class="text-lime-300">This week {{ end($streamsPerWeek) }}</span>
            </div>
        </div>

        <ul class="flex flex-wrap gap-x-10 gap-y-4 lg:justify-end">
            <li class="min-w-36">
                <p class="text-3xl font-black tabular-nums text-lime-300">{{ $short($growth->views) }}</p>
                <x-sparkline :values="$growth->cumulativeViews" color="#a3e635" class="mt-1 h-5 w-36" />
                <p class="mt-1 text-[10px] uppercase tracking-[0.2em] text-neutral-500">Views together this year</p>
            </li>
            @if ($growth->streamsMultiplier)
                <li>
                    <p class="text-3xl font-black tabular-nums text-lime-300">{{ $growthLabel($growth->streamsMultiplier) }}</p>
                    <p class="mt-1 max-w-36 text-[10px] uppercase leading-relaxed tracking-[0.2em] text-neutral-500">Streams, last 90 days vs a year ago</p>
                </li>
            @endif
            @if ($growth->hoursMultiplier)
                <li>
                    <p class="text-3xl font-black tabular-nums text-lime-300">{{ $growthLabel($growth->hoursMultiplier) }}</p>
                    <p class="mt-1 max-w-36 text-[10px] uppercase leading-relaxed tracking-[0.2em] text-neutral-500">Hours live, last 90 days vs a year ago</p>
                </li>
            @endif
            @if ($growth->recordMonth)
                <li>
                    <p class="text-3xl font-black text-lime-300">{{ $growth->recordMonth['label'] }}</p>
                    <p class="mt-1 max-w-36 text-[10px] uppercase leading-relaxed tracking-[0.2em] text-neutral-500">Busiest month yet · {{ $growth->recordMonth['streams'] }} streams</p>
                </li>
            @endif
            <li>
                <p class="text-3xl font-black tabular-nums">{{ number_format($growth->hours) }}</p>
                <p class="mt-1 max-w-36 text-[10px] uppercase leading-relaxed tracking-[0.2em] text-neutral-500">Hours of streams this year · {{ number_format($growth->streams) }} streams</p>
            </li>
        </ul>
    </section>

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
                                Live for <span data-since="{{ $live->started_at->getTimestamp() }}">{{ $live->durationLabel() }}</span>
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
                            @if ($live->viewers !== null) · <span data-count="viewers-{{ $channel->id }}">{{ number_format($live->viewers) }}</span> watching @endif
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
            @forelse ($upcoming as $stream)
                <a href="{{ $stream->url() }}" target="_blank" rel="noopener" class="flex gap-3 text-sm hover:text-white">
                    <span class="w-24 shrink-0 font-semibold tabular-nums text-neutral-200">{{ $stream->scheduledLabel($tz) }}</span>
                    <span class="min-w-0 truncate text-neutral-400">{{ $stream->channel->displayName() }}</span>
                </a>
            @empty
                <p class="text-sm text-neutral-600">Nothing scheduled.</p>
            @endforelse
            <footer class="flex items-center justify-between gap-3 pt-2 text-[10px] uppercase tracking-[0.3em] text-neutral-600">
                <p class="flex items-center gap-1.5">
                    <span class="size-1.5 rounded-full bg-lime-400" data-pulse></span>
                    <span data-updated>Updated {{ $lastSync?->diffForHumans() ?? 'never' }}</span>
                </p>
                <span class="flex items-center gap-3">
                    <button type="button" data-notify hidden class="cursor-pointer uppercase tracking-[0.3em] hover:text-neutral-300 aria-pressed:text-lime-400"></button>
                    <a href="{{ config('streams.repository') }}" target="_blank" rel="noopener" class="hover:text-neutral-300">Source on GitHub</a>
                </span>
            </footer>
        </div>
    </section>
</body>
</html>
