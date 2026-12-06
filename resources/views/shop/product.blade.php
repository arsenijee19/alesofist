@extends('shop.layout')
@section('title', $product->name)
@section('description', \Illuminate\Support\Str::limit(trim(strip_tags($description)) ?: $product->name, 150))
@section('content')
<div class="wrap section product-page">
<nav class="crumb" aria-label="Putanja proizvoda"><a href="{{ route('catalog') }}">Prodavnica</a> / <a href="{{ \App\Shop\Collections::url($product->category_slug) }}">{{ $product->category }}</a></nav>
<div class="product product-overview">
@php($gallery = json_decode($product->supplier_gallery ?? '[]', true))
@php($cover = $product->image ?: (isset($gallery[0]['key']) ? route('merchantpro.image', $gallery[0]['key']) : null))
<div class="product-media" data-product-gallery><div class="art shade-{{ $product->id % 4 }}">@php($giftCover = $product->kind === 'gift' && in_array((string) $product->remote_id, ['492','493','580'], true))@if($giftCover)@include('shop.gift-art')@elseif($cover)<img src="{{ $cover }}" alt="{{ $product->name }}" fetchpriority="high" data-gallery-main>@else<strong>{{ $product->platform }}</strong>@endif</div>
@if(!$giftCover && count($gallery) > 1)<div class="supplier-gallery">@foreach($gallery as $image)<a href="{{ route('merchantpro.image', $image['key']) }}" @if($cover === route('merchantpro.image', $image['key'])) aria-current="true" @endif><img src="{{ route('merchantpro.image', $image['key']) }}" alt="{{ $image['caption'] ?: $product->name }}" loading="lazy"></a>@endforeach</div>@endif</div>
<div class="product-buy"><div class="product-meta"><span>{{ $product->platform }}</span><span>{{ \App\Shop\Catalog::KINDS[$product->kind] }}</span></div><h1>{{ $product->name }}</h1>
<form data-variants="{{ $variants->toJson() }}" @if($product->from_price) data-from-price="{{ \App\Shop\Catalog::money($product->from_price) }}" @endif action="{{ route('cart') }}" method="post">@csrf
<div class="variant-fields"></div>
<noscript><label>Varijanta<select name="variant" required><option value="">Izaberite varijantu</option>@foreach($variants as $variant)<option value="{{ $variant['id'] }}" @disabled(!$variant['available'])>{{ implode(' / ', (array) $variant['options']) ?: 'Osnovna varijanta' }} · {{ $variant['price'] }}</option>@endforeach</select></label><button class="button"><x-shop-icon name="cart" /> Dodajte u korpu</button></noscript>
<input type="number" value="1" name="quantity" hidden>
<div class="purchase" hidden><div class="purchase-value"><small>Vaša cena</small><output class="price" aria-live="polite"></output></div><button class="button" disabled><x-shop-icon name="cart" /> Dodajte u korpu</button></div>
</form>
</div>
</div>
@if(!in_array($product->kind, ['physical','service'], true))
<section class="product-facts" aria-label="Isporuka i korišćenje">
<div><strong>Šta dobijate</strong><p>{{ match($product->kind) {
    'account' => 'Pristupne podatke za nalog sa igrom i uputstvo za podešavanje.',
    'subscription' => 'Pretplatu u trajanju i formatu koji ste izabrali.',
    'gift','code' => 'Digitalni kod za izabranu vrednost ili izdanje.',
    default => 'Dopunu u izabranom iznosu.',
} }}</p></div>
<div><strong>Isporuka</strong><p>Podatke i uputstvo šaljemo na email nakon potvrde uplate.</p></div>
@if($product->kind === 'account' && str_contains($variants->toJson(), 'Primary') && str_contains($variants->toJson(), 'Secondary'))
<div><strong>Primary</strong><p>Igru preuzimate sa dobijenog naloga i pokrećete je sa svog profila na odabranoj konzoli.</p></div>
<div><strong>Secondary</strong><p>Igru pokrećete sa dobijenog naloga.</p></div>
@endif
</section>
@endif
<section class="product-details"><h2>Opis proizvoda</h2><div class="product-description">{!! $description !!}</div></section>
@include('shop.contact-actions')
</div>
@endsection
