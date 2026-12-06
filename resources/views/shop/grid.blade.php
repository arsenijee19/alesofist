<div class="grid">
@forelse($products as $product)
<a class="card" href="{{ route('product', $product->slug) }}">
<div class="art shade-{{ $product->id % 4 }}">
@php($cover = $product->image ?: (($key = data_get(json_decode($product->supplier_gallery ?? '[]', true), '0.key')) ? route('merchantpro.image', $key) : null))
@if($product->kind === 'gift' && in_array((string) $product->remote_id, ['492','493','580'], true))
@include('shop.gift-art')
@elseif($cover)<img src="{{ $cover }}" alt="" loading="lazy" decoding="async" referrerpolicy="no-referrer">
@else <strong>{{ $product->platform }}</strong> @endif
</div>
<div class="card-body"><small>{{ $product->platform }} · {{ $product->category }}</small><h3>{{ $product->name }}</h3>
<div class="card-bottom"><p class="card-price">{{ $product->from_price > 0 ? \App\Shop\Catalog::money($product->from_price) : 'Trenutno nedostupno' }}</p><span class="card-arrow" aria-hidden="true">↗</span></div></div>
</a>
@empty
<p>Trenutno nema proizvoda za izabrane kriterijume.</p>
@endforelse
</div>
