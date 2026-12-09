@props(['title' => 'Legal information', 'description' => ''])
<!doctype html><html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="description" content="{{ $description }}">
<title>{{ $title }} · {{ $erpSettings->get('company_name') }}</title>
<link rel="icon" type="image/webp" href="{{ asset('images/brand/favicon.webp') }}">
@vite(['resources/css/app.css','resources/js/app.js'])
<link rel="stylesheet" href="{{ asset('css/brand-fonts.css') }}"><link rel="stylesheet" href="{{ asset('css/administration.css') }}?v={{ filemtime(public_path('css/administration.css')) }}"><link rel="stylesheet" href="{{ asset('css/design-system.css') }}?v={{ filemtime(public_path('css/design-system.css')) }}"><style>:root{--erp-brand:{{ $erpSettings->get('brand_color') }}}</style>
</head><body class="legal-body">
<header class="legal-topbar"><x-ui.brand /><nav class="legal-nav" aria-label="Legal documents"><a href="{{ route('legal.privacy') }}" @if(request()->routeIs('legal.privacy')) aria-current="page" @endif>Privacy policy</a><a href="{{ route('legal.terms') }}" @if(request()->routeIs('legal.terms')) aria-current="page" @endif>Terms of service</a>
@auth<a href="{{ route('dashboard') }}"><x-ui.icon name="grid" />Workspace</a>
@else<a href="{{ route('login') }}"><x-ui.icon name="arrow" />Sign in</a>
@endauth</nav></header>
<main class="legal-main">{{ $slot }}</main>
<footer class="legal-footer"><span>© {{ now()->year }} {{ $erpSettings->get('company_name') }}. All rights reserved.</span><span class="legal-footer-links"><a href="{{ route('legal.privacy') }}">Privacy policy</a><a href="{{ route('legal.terms') }}">Terms of service</a><a href="https://gwosevo.com" target="_blank" rel="noopener noreferrer">gwosevo.com ↗</a></span></footer>
</body></html>
