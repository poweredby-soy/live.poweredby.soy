@props(['dark' => false])
@php
    $group = $dark
        ? 'inline-flex rounded-md bg-neutral-900 p-0.5 text-xs font-medium text-neutral-400'
        : 'inline-flex rounded-md bg-neutral-100 p-0.5 text-xs font-medium text-neutral-500';
    $button = $dark
        ? 'rounded px-2.5 py-1 hover:text-white [&.is-active]:bg-neutral-700 [&.is-active]:text-white'
        : 'rounded px-2.5 py-1 hover:text-neutral-900 [&.is-active]:bg-white [&.is-active]:text-neutral-900 [&.is-active]:shadow-sm';
@endphp
<div class="flex flex-wrap gap-2">
    <div class="{{ $group }}">
        <button type="button" data-metric="views" class="{{ $button }}">Views</button>
        <button type="button" data-metric="peak" class="{{ $button }}">Peak</button>
        <button type="button" data-metric="average" class="{{ $button }}">Average</button>
    </div>
    <div class="{{ $group }}">
        <button type="button" data-mode="split" class="{{ $button }}">Per channel</button>
        <button type="button" data-mode="stacked" class="{{ $button }}">Stacked</button>
    </div>
</div>
