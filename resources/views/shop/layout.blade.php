@php($shop = \App\Shop\Catalog::settings())
<!doctype html>
<html lang="sr-Latn">
<head>
<meta charset="utf-8">
@if(request()->is('admin*'))<meta name="csrf-token" content="{{ csrf_token() }}">@endif
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>@yield('title', 'GameStore') · Igre, oprema i servis</title>
<meta name="description" content="@yield('description', 'Digitalne igre, pretplate, gaming oprema i servis konzola.')">
@if(request()->is('admin*','korpa','porudzbina/*','servis-konzola/pracenje/*') || request()->filled('q'))
<meta name="robots" content="noindex,follow">
@else
<link rel="canonical" href="{{ url()->current() }}">
@endif
<link rel="icon" href="{{ asset('favicon.ico') }}" sizes="32x32">
<link rel="icon" type="image/png" href="{{ asset('assets/icon-192.png') }}" sizes="192x192">
<link rel="apple-touch-icon" href="{{ asset('assets/icon-180.png') }}">
<meta name="theme-color" content="#4b1f4f">
<link rel="stylesheet" href="{{ asset('assets/shop.css').'?v='.(is_file(public_path('assets/shop.css')) ? filemtime(public_path('assets/shop.css')) : '1') }}">
<link rel="stylesheet" href="{{ asset('assets/interface.css').'?v='.(is_file(public_path('assets/interface.css')) ? filemtime(public_path('assets/interface.css')) : '1') }}">
<script src="{{ asset('assets/shop.js').'?v='.(is_file(public_path('assets/shop.js')) ? filemtime(public_path('assets/shop.js')) : '1') }}" defer></script>
<script src="{{ asset('assets/controls.js').'?v='.(is_file(public_path('assets/controls.js')) ? filemtime(public_path('assets/controls.js')) : '1') }}" defer></script>
</head>
<body @class(['admin-body' => request()->is('admin*')])>
<a class="skip-link" href="#glavni-sadrzaj">Preskočite na sadržaj</a>
@unless(request()->is('admin*'))
<header class="header">
<div class="wrap top">
<a class="brand" href="{{ route('home') }}"><img class="mark-logo" src="{{ asset('assets/icon-64.png') }}" alt="" width="32" height="32"> Game<span>Store</span></a>
<form class="search" action="{{ route('catalog') }}" role="search">
<input type="search" name="q" value="{{ request('q') }}" placeholder="Pretražite igre, pretplate i opremu" aria-label="Pretraga proizvoda" autocomplete="off">
<button aria-label="Pretražite" type="submit"><x-shop-icon name="search" /><span>Pretražite</span></button>
<div class="suggest" id="predlozi-pretrage" aria-label="Predlozi pretrage" hidden></div>
</form>
<a class="cartlink" href="{{ route('cart') }}"><x-shop-icon name="cart" /><span>Korpa</span><b>{{ array_sum(session('cart', [])) }}</b></a>
</div>
<nav class="wrap nav" aria-label="Glavni meni" tabindex="0">
<a href="{{ route('catalog') }}" @if(request()->routeIs('catalog') && !request()->route('category')) aria-current="page" @endif>Prodavnica</a>
@foreach(\App\Shop\Collections::NAV as $slug)
<a href="{{ \App\Shop\Collections::url($slug) }}" @if(request()->route('collection') === \App\Shop\Collections::SHORT[$slug]) aria-current="page" @endif>{{ \App\Shop\Collections::ITEMS[$slug][0] }}</a>
@endforeach
<a class="service-nav" href="{{ route('service') }}">Servis konzola</a>
</nav>
</header>
@endunless
<main id="glavni-sadrzaj" tabindex="-1">
@unless(request()->is('admin*') && !request()->routeIs('login'))
@include('shop.notices')
@endunless
@yield('content')
</main>
@unless(request()->is('admin*'))
<footer class="store-footer">
    <div class="wrap foot">
        <a class="brand" href="{{ route('home') }}"><img class="mark-logo" src="{{ asset('assets/icon-64.png') }}" alt="" width="32" height="32"> Game<span>Store</span></a>
        <a class="footer-logo" href="{{ route('home') }}" aria-label="Alesofist"><img src="{{ asset('assets/logo.png') }}" alt="Alesofist" width="120" height="120" loading="lazy"></a>
        <nav class="footer-links" aria-label="Podrška i informacije">
            <a href="{{ route('info', 'kontakt') }}">Kontakt</a>
            <a href="{{ route('info', 'uslovi') }}">Uslovi prodaje</a>
            <a href="{{ route('info', 'privatnost') }}">Privatnost</a>
            <a href="{{ route('info', 'reklamacije') }}">Reklamacije</a>
            <a href="{{ route('service.lookup') }}">Pratite servis</a>
        </nav>
        <a class="footer-phone" href="tel:+381644671806"><x-shop-icon name="phone" /> +381 64 467 1806</a>
    </div>
</footer>
@endunless
</body>
</html>
