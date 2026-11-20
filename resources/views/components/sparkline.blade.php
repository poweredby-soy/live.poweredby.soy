@props(['values' => [], 'color' => 'currentColor', 'fill' => true])
@php
    $values = array_values($values);
    $n = count($values);
    $max = max($values ?: [1]) ?: 1;
    $min = min($values ?: [0]);
    $range = max($max - $min, 1);
    $points = collect($values)->map(fn ($v, $i) => round($n > 1 ? $i / ($n - 1) * 100 : 50, 2).','.round(30 - ($v - $min) / $range * 26 - 2, 2))->implode(' ');
@endphp
<svg viewBox="0 0 100 30" preserveAspectRatio="none" {{ $attributes->merge(['class' => 'w-full']) }}>
    @if ($n > 1)
        @if ($fill)
            <polygon points="0,30 {{ $points }} 100,30" fill="{{ $color }}" opacity="0.15" />
        @endif
        <polyline points="{{ $points }}" fill="none" stroke="{{ $color }}" stroke-width="1.5" vector-effect="non-scaling-stroke" stroke-linejoin="round" />
    @elseif ($n === 1)
        <line x1="0" x2="100" y1="15" y2="15" stroke="{{ $color }}" stroke-width="1.5" stroke-dasharray="3 3" vector-effect="non-scaling-stroke" />
    @endif
</svg>
