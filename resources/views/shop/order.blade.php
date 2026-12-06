@extends('shop.layout')
@section('title','Porudžbina')
@section('content')
<div class="wrap section readable order-page"><div class="order-hero"><h1>Porudžbina {{ $order->reference }}</h1>
<p class="status">{{ ['awaiting'=>'Čeka uplatu','contact'=>'Čeka dogovor','paid'=>'Uplata potvrđena','delivered'=>'Isporučeno','cancelled'=>'Otkazano'][$order->status] }}</p></div>
<div class="panel">
@foreach($items as $item)<div class="line"><span>{{ $item->name }} × {{ $item->quantity }} <small>{{ implode(' · ', json_decode($item->options, true)) }}</small></span><strong>{{ \App\Shop\Catalog::money($item->price * $item->quantity) }}</strong></div>@endforeach
<h2>Ukupno {{ \App\Shop\Catalog::money($order->total) }}</h2>
</div>
@if($order->status === 'awaiting')
<section class="panel"><h2>Podaci za uplatu</h2>
<dl class="payment-details">
<dt>Primalac uplate</dt><dd>{{ $shop['bank_recipient'] ?? $shop['business_name'] ?? '' }}</dd>
@if(filled($shop['bank_name'] ?? null))<dt>Banka</dt><dd>{{ $shop['bank_name'] }}</dd>@endif
<dt>Broj računa</dt><dd>{{ $shop['bank_account'] ?? '' }}</dd>
<dt>Svrha</dt><dd>Porudžbina {{ $order->reference }}</dd>
</dl></section>
@endif
@if($order->status === 'contact' && !empty($shop['contact']))<section class="panel copy">{{ $shop['contact'] }}</section>@endif
@if(filled($order->note))<section class="panel"><h2>Napomena uz porudžbinu</h2><p class="copy">{{ \App\Shop\ShopCopy::clean($order->note) }}</p></section>@endif
@if($delivery)<section class="panel"><h2>Podaci za isporuku</h2><p class="copy">{{ $delivery }}</p></section>@endif
<p>Sačuvajte adresu ove stranice za praćenje porudžbine.</p></div>
@endsection
