{{-- Prototype switcher; remove once a design is picked. --}}
<nav class="fixed bottom-4 left-1/2 z-50 -translate-x-1/2 flex gap-1 rounded-full bg-black/85 p-1 text-sm text-white shadow-2xl ring-1 ring-white/20 backdrop-blur font-sans">
    @foreach ($designs as $key => $label)
        <a href="?design={{ $key }}" @class([
            'rounded-full px-3.5 py-1.5 transition',
            'bg-white text-black' => $design === $key,
            'hover:bg-white/15' => $design !== $key,
        ])>{{ $label }}</a>
    @endforeach
</nav>
<script>
    // Arrow keys flip between designs.
    addEventListener('keydown', (e) => {
        if (!['ArrowLeft', 'ArrowRight'].includes(e.key) || e.target.closest('input,textarea')) return;
        const keys = @json(array_keys($designs));
        const i = keys.indexOf(@json($design)) + (e.key === 'ArrowRight' ? 1 : -1);
        location.search = '?design=' + keys[(i + keys.length) % keys.length];
    });
</script>
