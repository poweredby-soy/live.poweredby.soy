@php
    $span = $windowEnd->getTimestamp() - $windowStart->getTimestamp();
    $pos = fn ($t) => max(0, min(100, ($t->getTimestamp() - $windowStart->getTimestamp()) / $span * 100));
    $nowPos = $pos(now());
    $dayCount = (int) $windowStart->diffInDays($windowEnd);
@endphp
<!DOCTYPE html>
<html lang="en" class="h-full">
<head>@include('designs._head')</head>
<body class="min-h-full bg-[#0b1020] text-slate-200 antialiased">
<main class="mx-auto max-w-7xl px-6 py-8 space-y-8">

    <header class="flex items-end justify-between border-b border-white/10 pb-5">
        <div>
            <p class="text-xs font-semibold uppercase tracking-[0.3em] text-cyan-400">Programme guide</p>
            <h1 class="mt-1 text-3xl font-bold text-white">Vegan streams</h1>
        </div>
        <div class="text-right">
            <p class="font-mono text-4xl font-light text-white tabular-nums">{{ now($tz)->format('H:i') }}</p>
            <p class="text-xs uppercase tracking-widest text-slate-400">{{ now($tz)->format('l j F') }}</p>
        </div>
    </header>

    {{-- On air strip --}}
    <section class="grid gap-3 grid-cols-[repeat(auto-fill,minmax(17rem,1fr))]">
        @foreach ($channels as $channel)
            @php $live = $channel->liveStream; @endphp
            <div @class([
                'relative overflow-hidden rounded-lg p-4',
                'bg-gradient-to-br from-red-600/30 to-transparent ring-1 ring-red-500/50' => $live,
                'bg-white/[0.03] ring-1 ring-white/10' => ! $live,
            ])>
                <div class="flex items-center gap-3">
                    <img src="{{ $channel->thumbnail_url }}" alt="" class="size-9 rounded" style="box-shadow: 0 0 0 2px {{ $channel->color }}">
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-sm font-semibold text-white">{{ $channel->displayName() }}</p>
                        <p class="text-xs uppercase tracking-wider {{ $live ? 'text-red-400' : 'text-slate-500' }}">
                            @if ($live)
                                ● On air · {{ $live->durationLabel() }}
                            @elseif ($channel->nextStream)
                                Next · {{ $channel->nextStream->scheduledLabel($tz) }}
                            @else
                                Off air
                            @endif
                        </p>
                    </div>
                    @if ($live)
                        <p class="font-mono text-2xl text-white tabular-nums">{{ $live->viewers ?? '—' }}</p>
                    @endif
                </div>
                @if ($live)
                    <a href="{{ $live->url() }}" target="_blank" rel="noopener" class="mt-3 block truncate text-sm text-slate-300 hover:text-white">{{ $live->title }}</a>
                @endif
            </div>
        @endforeach
    </section>

    {{-- Timeline grid --}}
    <section class="rounded-xl bg-white/[0.02] ring-1 ring-white/10">
      <div class="relative">
        <div class="pointer-events-none absolute inset-y-0 z-10 w-px bg-cyan-400/80" style="left: calc(11rem + (100% - 11rem) * {{ $nowPos / 100 }})"></div>
        <div class="flex">
            <div class="w-44 shrink-0 border-r border-white/10"></div>
            <div class="relative h-10 flex-1">
                @for ($d = 0; $d < $dayCount; $d++)
                    @php $day = $windowStart->addDays($d); @endphp
                    <div class="absolute inset-y-0 border-l border-white/10 pl-2 pt-3 text-[11px] uppercase tracking-wider {{ $day->isToday() ? 'text-cyan-300 font-semibold' : 'text-slate-500' }}"
                         style="left: {{ $d / $dayCount * 100 }}%">
                        {{ $day->isToday() ? 'Today' : $day->format('D j') }}
                    </div>
                @endfor
            </div>
        </div>

        @foreach ($channels as $channel)
            <div class="flex border-t border-white/10">
                <div class="flex w-44 shrink-0 items-center gap-2 border-r border-white/10 px-4 py-5">
                    <span class="size-2.5 rounded-full" style="background: {{ $channel->color }}"></span>
                    <span class="truncate text-sm font-medium text-white">{{ $channel->displayName() }}</span>
                </div>
                <div class="relative flex-1">
                    @for ($d = 1; $d < $dayCount; $d++)
                        <div class="absolute inset-y-0 border-l border-white/5" style="left: {{ $d / $dayCount * 100 }}%"></div>
                    @endfor

                    @foreach ($timeline[$channel->id] ?? [] as $stream)
                        @php
                            $start = $stream->started_at ?? $stream->scheduled_start_at;
                            $end = $stream->ended_at ?? ($stream->status->value === 'live' ? now() : $start->copy()->addHours(2));
                            $left = $pos($start);
                            $width = max(0.5, $pos($end) - $left);
                        @endphp
                        <a href="{{ $stream->url() }}" target="_blank" rel="noopener"
                           title="{{ $stream->title }} · {{ $start->setTimezone($tz)->format('D H:i') }}{{ $stream->durationLabel() ? ' · '.$stream->durationLabel() : '' }}{{ $stream->total_views !== null ? ' · '.number_format($stream->total_views).' views' : '' }}"
                           @class([
                               'absolute top-3 bottom-3 rounded-sm transition hover:brightness-125',
                               'animate-pulse' => $stream->status->value === 'live',
                           ])
                           style="left: {{ $left }}%; width: {{ $width }}%;
                                  @if ($stream->status->value === 'upcoming') border: 1.5px dashed {{ $channel->color }}; background: transparent;
                                  @elseif ($stream->status->value === 'live') background: #ef4444; box-shadow: 0 0 12px #ef4444;
                                  @else background: {{ $channel->color }}; opacity: .75; @endif"></a>
                    @endforeach
                </div>
            </div>
        @endforeach

      </div>
        <div class="flex items-center gap-5 border-t border-white/10 px-4 py-2 text-[11px] text-slate-400">
            <span class="flex items-center gap-1.5"><span class="h-2 w-4 rounded-sm bg-slate-400/75"></span>Streamed</span>
            <span class="flex items-center gap-1.5"><span class="h-2 w-4 rounded-sm bg-red-500"></span>Live</span>
            <span class="flex items-center gap-1.5"><span class="h-2 w-4 rounded-sm border border-dashed border-slate-400"></span>Scheduled</span>
            <span class="flex items-center gap-1.5"><span class="h-3 w-px bg-cyan-400"></span>Now</span>
        </div>
    </section>

    <section class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-3">
            <h2 class="text-xs font-semibold uppercase tracking-[0.25em] text-slate-400">Coming up</h2>
            @forelse ($upcoming as $stream)
                <a href="{{ $stream->url() }}" target="_blank" rel="noopener" class="flex gap-3 rounded-lg bg-white/[0.03] p-3 ring-1 ring-white/10 hover:bg-white/[0.06]">
                    <p class="w-24 shrink-0 font-mono text-sm text-cyan-300">{{ $stream->scheduledLabel($tz) }}</p>
                    <div class="min-w-0">
                        <p class="truncate text-sm text-white">{{ $stream->title }}</p>
                        <p class="text-xs text-slate-500">{{ $stream->channel->displayName() }}</p>
                    </div>
                </a>
            @empty
                <p class="rounded-lg bg-white/[0.03] p-4 text-sm text-slate-500 ring-1 ring-white/10">Nothing in the schedule.</p>
            @endforelse
        </div>
        <div class="space-y-3 lg:col-span-2">
            <h2 class="text-xs font-semibold uppercase tracking-[0.25em] text-slate-400">Ratings · total views per day</h2>
            <div class="h-56 rounded-lg bg-white/[0.03] p-3 ring-1 ring-white/10">
                @if ($hasHistory)
                    <canvas id="history-chart" data-chart='@json($chart)' data-text-color="#94a3b8" data-grid-color="rgba(255,255,255,0.06)"></canvas>
                @else
                    <p class="pt-20 text-center text-sm text-slate-500">Ratings appear once streams are recorded.</p>
                @endif
            </div>
        </div>
    </section>
</main>
@include('designs._switcher')
</body>
</html>
