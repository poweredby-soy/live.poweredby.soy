{{-- Tiny bar chart with its own scale. Today's bar (the last) is highlighted. --}}
@props(['values' => [], 'color' => 'currentColor'])
@php
    $values = array_values($values);
    $n = max(count($values), 1);
    $max = max($values ?: [0]) ?: 1;
    $gap = 0.25;
@endphp
<svg viewBox="0 0 {{ $n }} 20" preserveAspectRatio="none" {{ $attributes->merge(['class' => 'w-full']) }}>
    @foreach ($values as $i => $v)
        @if ($v > 0)
            @php $h = max(1, $v / $max * 20); @endphp
            <rect x="{{ $i + $gap / 2 }}" y="{{ 20 - $h }}" width="{{ 1 - $gap }}" height="{{ $h }}"
                  fill="{{ $color }}" opacity="{{ $loop->last ? 1 : 0.55 }}"><title>{{ number_format($v) }}</title></rect>
        @else
            <rect x="{{ $i + $gap / 2 }}" y="19.5" width="{{ 1 - $gap }}" height="0.5" fill="{{ $color }}" opacity="0.2" />
        @endif
    @endforeach
</svg>
