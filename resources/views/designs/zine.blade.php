@php
    $words = ['Nobody', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten', 'Eleven', 'Twelve'];
    $liveCount = $channels->filter(fn ($c) => $c->liveStream)->count();
    $total = $channels->count();
    $headline = match (true) {
        $liveCount === 0 => 'All quiet on the vegan front.',
        $liveCount === $total && $total > 1 => ($total === 2 ? 'Both' : 'All '.strtolower($words[$total] ?? $total)).' are live.',
        default => ($words[$liveCount] ?? $liveCount).' of '.strtolower($words[$total] ?? $total).' '.($liveCount === 1 ? 'is' : 'are').' live.',
    };
    $serif = "'Iowan Old Style', 'Palatino Linotype', Palatino, Georgia, serif";
@endphp
<!DOCTYPE html>
<html lang="en" class="h-full">
<head>@include('designs._head')</head>
<body class="min-h-full bg-[#f3eee3] text-[#1a1714] antialiased" style="font-family: {{ $serif }}">
<main class="mx-auto max-w-6xl px-6 py-8 pb-28">

    {{-- Masthead --}}
    <header class="border-b-[6px] border-double border-[#1a1714] pb-3 text-center">
        <div class="flex items-center justify-between border-b border-[#1a1714] pb-2 font-mono text-[11px] uppercase tracking-widest">
            <span>{{ now($tz)->format('l, j F Y') }}</span>
            <span>Late edition · {{ now($tz)->format('H:i') }}</span>
            <span>{{ number_format($totalLive) }} readers watching</span>
        </div>
        <h1 class="mt-4 text-[clamp(2.5rem,7vw,5.5rem)] font-black leading-none tracking-tight">The Vegan Stream Daily</h1>
        <p class="mt-2 font-mono text-[11px] uppercase tracking-[0.4em]">All the streams fit to watch</p>
    </header>

    {{-- Headline --}}
    <section class="border-b border-[#1a1714] py-8 text-center">
        <h2 class="text-[clamp(2.5rem,8vw,6.5rem)] font-black italic leading-[0.95] tracking-tight">{{ $headline }}</h2>
        @if ($totalLive > 0)
            <p class="mt-4 text-xl">
                A combined audience of <span class="font-mono font-bold">{{ number_format($totalLive) }}</span> people is tuned in at this hour.
            </p>
        @endif
    </section>

    @php
        // Live or scheduled channels get a full article; the rest go in the briefs.
        $featured = $channels->filter(fn ($c) => $c->liveStream || $c->nextStream);
        $briefs = $channels->diff($featured);
    @endphp

    {{-- gap-px over an ink background draws the column rules, however the grid wraps --}}
    @if ($featured->isNotEmpty())
    <section class="grid gap-px border-b border-[#1a1714] bg-[#1a1714] grid-cols-[repeat(auto-fit,minmax(17rem,1fr))]">
        @foreach ($featured as $channel)
            @php $live = $channel->liveStream; @endphp
            <article class="space-y-4 bg-[#f3eee3] p-6">
                <p class="font-mono text-[11px] uppercase tracking-widest">{{ $live ? 'Live report' : ($channel->nextStream ? 'Coming up' : 'Off the air') }}</p>
                <h3 class="text-3xl font-black leading-tight">{{ $channel->displayName() }}</h3>
                <img src="{{ $channel->thumbnail_url }}" alt="" class="w-full aspect-[4/3] object-cover grayscale contrast-125 mix-blend-multiply">
                @if ($live)
                    <p class="text-lg leading-relaxed first-letter:float-left first-letter:mr-2 first-letter:text-6xl first-letter:font-black first-letter:leading-[0.8]">
                        Went live at {{ $live->started_at->setTimezone($tz)->format('H:i') }} and has been on for {{ $live->durationLabel() }},
                        {{ $live->viewers !== null ? 'currently holding the attention of' : 'though the viewer count is kept private.' }}
                        @if ($live->viewers !== null)
                            <span class="font-mono font-bold">{{ number_format($live->viewers) }}</span> viewers
                            (peak <span class="font-mono">{{ number_format($live->peak_viewers ?? 0) }}</span>).
                        @endif
                        Today's topic: <a href="{{ $live->url() }}" target="_blank" rel="noopener" class="italic underline decoration-1 underline-offset-2 hover:bg-[#1a1714] hover:text-[#f3eee3]">“{{ $live->title }}”</a>
                    </p>
                    <x-sparkline :values="$sparklines[$channel->id] ?? []" color="#1a1714" :fill="false" class="h-10" />
                @elseif ($next = $channel->nextStream)
                    <p class="text-lg leading-relaxed">
                        Scheduled to return <strong>{{ $next->scheduledLabel($tz) }}</strong> with
                        <a href="{{ $next->url() }}" target="_blank" rel="noopener" class="italic underline">“{{ $next->title }}”</a>.
                    </p>
                @else
                    <p class="text-lg leading-relaxed text-[#1a1714]/70">
                        No broadcast at present.
                        @if ($last = $channel->lastStream)
                            Last seen live {{ $last->ended_at->diffForHumans() }}, with “{{ $last->title }}”.
                        @endif
                    </p>
                @endif
            </article>
        @endforeach
    </section>
    @endif

    @if ($briefs->isNotEmpty())
        <section class="border-b border-[#1a1714] py-4">
            <p class="text-sm leading-relaxed">
                <span class="mr-2 font-mono text-[11px] font-bold uppercase tracking-widest">Off the air ·</span>
                @foreach ($briefs as $channel)
                    <strong>{{ $channel->displayName() }}</strong>@if ($last = $channel->lastStream), last seen {{ $last->ended_at->diffForHumans() }}@endif{{ $loop->last ? '.' : ';' }}
                @endforeach
            </p>
        </section>
    @endif

    <section class="grid gap-8 py-8 md:grid-cols-3">
        {{-- Listings --}}
        <div class="space-y-3">
            <h3 class="border-b-2 border-[#1a1714] pb-1 font-mono text-xs font-bold uppercase tracking-widest">Listings</h3>
            @forelse ($upcoming as $stream)
                <p class="flex gap-3 border-b border-dotted border-[#1a1714]/40 pb-2">
                    <span class="w-28 shrink-0 font-mono text-sm">{{ $stream->scheduledLabel($tz) }}</span>
                    <a href="{{ $stream->url() }}" target="_blank" rel="noopener" class="hover:underline"><strong>{{ $stream->channel->displayName() }}.</strong> {{ $stream->title }}</a>
                </p>
            @empty
                <p class="italic text-[#1a1714]/60">No broadcasts announced.</p>
            @endforelse

            <h3 class="mt-8 border-b-2 border-[#1a1714] pb-1 font-mono text-xs font-bold uppercase tracking-widest">In the archive</h3>
            @foreach ($recent->take(6) as $stream)
                <p class="border-b border-dotted border-[#1a1714]/40 pb-2 text-sm">
                    <span class="font-mono">{{ $stream->started_at->setTimezone($tz)->format('D j M') }}</span> ·
                    <strong>{{ $stream->channel->displayName() }}</strong> ·
                    <a href="{{ $stream->url() }}" target="_blank" rel="noopener" class="italic hover:underline">{{ $stream->title }}</a>
                    <span class="font-mono text-[#1a1714]/60">({{ $stream->durationLabel() }}{{ $stream->total_views !== null ? ', '.number_format($stream->total_views).' views' : '' }})</span>
                </p>
            @endforeach
        </div>

        {{-- Chart --}}
        <div class="space-y-3 md:col-span-2">
            <div class="flex items-center justify-between border-b-2 border-[#1a1714] pb-1">
                <h3 class="font-mono text-xs font-bold uppercase tracking-widest">Audience figures, by day</h3>
                <div class="flex gap-3 font-mono text-xs uppercase" data-metric-toggle>
                    <button type="button" data-metric="views" class="px-2">Views</button>
                    <button type="button" data-metric="peak" class="px-2">Peak</button>
                    <button type="button" data-metric="average" class="px-2">Average</button>
                </div>
            </div>
            <div class="h-72">
                @if ($hasHistory)
                    <canvas id="history-chart" data-chart='@json($chart)'
                            data-colors='["#1a1714","#8a8277","#c9c0b0","#5a544c","#b0a797","#3a3530","#a39a8b","#706960"]'
                            data-text-color="#1a1714" data-grid-color="rgba(26,23,20,0.12)"
                            data-font="ui-monospace, monospace"></canvas>
                @else
                    <p class="pt-24 text-center italic">Figures to follow in later editions.</p>
                @endif
            </div>
            @include('designs._metric-caption', ['class' => 'font-mono text-[11px] text-[#1a1714]/60'])
        </div>
    </section>
</main>
@include('designs._switcher')
</body>
</html>
