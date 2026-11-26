<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="vapid-public-key" content="{{ config('webpush.vapid.public_key') }}">
<meta name="referrer" content="no-referrer">{{-- yt3.ggpht.com rejects avatar requests with foreign referrers --}}
{{-- The tab icon is the live signal: red while anyone streams, grey otherwise. --}}
@php($icon = $channels->contains(fn ($c) => $c->liveStream) ? 'favicon' : 'favicon-idle')
<link rel="icon" href="/{{ $icon }}.ico" sizes="any">
<link rel="icon" type="image/png" sizes="32x32" href="/{{ $icon }}-32x32.png">
<link rel="icon" type="image/png" sizes="16x16" href="/{{ $icon }}-16x16.png">
<link rel="apple-touch-icon" href="/apple-touch-icon.png">
<link rel="manifest" href="/site.webmanifest">
<meta name="theme-color" content="#000000">
<title>Vegan streams</title>
@vite(['resources/css/app.css', 'resources/js/app.js'])
