<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="vapid-public-key" content="{{ config('webpush.vapid.public_key') }}">
<meta name="referrer" content="no-referrer">{{-- yt3.ggpht.com rejects avatar requests with foreign referrers --}}
<title>{{ $channels->contains(fn ($c) => $c->liveStream) ? '🔴 ' : '' }}Vegan streams</title>
@vite(['resources/css/app.css', 'resources/js/app.js'])
