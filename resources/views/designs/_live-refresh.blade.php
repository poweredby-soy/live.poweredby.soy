<script>
    // Swap in fresh markup every minute instead of reloading, so a wall display never flashes.
    // Scripts in the fetched body don't run again; listeners bound to window (the switcher) survive.
    setInterval(async () => {
        if (document.hidden) return;
        try {
            const html = await (await fetch(location.href, { headers: { 'X-Live-Refresh': '1' } })).text();
            const fresh = new DOMParser().parseFromString(html, 'text/html');
            document.title = fresh.title;
            document.body.replaceWith(fresh.body);
        } catch {
            // Offline or server restarting: keep showing the last good state.
        }
    }, 60_000);
</script>
