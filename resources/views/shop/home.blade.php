@extends('shop.layout')
@section('content')
<section class="hero home-hero">
<div class="wrap hero-inner">
<h1>{{ ($shop['hero_title'] ?? '') ?: 'Igre, pretplate i oprema za Vašu konzolu' }}</h1>
<p>{{ ($shop['hero_text'] ?? '') ?: 'Izaberite sledeću igru, produžite pretplatu ili zakažite servis konzole.' }}</p>
<div class="actions"><a class="button" href="{{ route('catalog') }}">Pogledajte ponudu <span aria-hidden="true">↗</span></a><a class="button secondary" href="{{ route('service') }}">Servis konzola</a></div>
</div>
</section>
<div class="wrap">
<section class="platforms" aria-label="Kupovina prema platformi">
@foreach(['PS5' => 'PlayStation 5','PS4' => 'PlayStation 4','Xbox' => 'Xbox','PC' => 'PC'] as $platform => $label)
<a href="{{ \App\Shop\Collections::url(['PS5'=>'ps5-igre','PS4'=>'ps4-igre','Xbox'=>'xbox'][$platform] ?? null, $platform === 'PC' ? ['platform'=>'PC'] : []) }}"><strong>{{ $label }}</strong><span aria-hidden="true">↗</span></a>
@endforeach
</section>
@if($products->isNotEmpty())
<section class="section home-featured"><div class="section-head"><h2>Izdvojeno iz ponude</h2><a class="section-link" href="{{ route('catalog') }}">Svi proizvodi <x-shop-icon name="arrow" /></a></div>
@include('shop.grid')
</section>
@endif
<section class="service-banner section"><div><h2>Servis konzola i kontrolera</h2><p>Opišite kvar i pratite status servisnog zahteva.</p></div><a class="button secondary" href="{{ route('service') }}">Pošaljite zahtev</a></section>
<section class="brand-banner" aria-label="Alesofist"><img src="{{ asset('assets/logo-large.jpg') }}" alt="Alesofist" width="554" height="554" loading="lazy"></section>
</div>
@endsection
