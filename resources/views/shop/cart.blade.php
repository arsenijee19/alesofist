@extends('shop.layout')
@section('title', 'Korpa')
@section('content')
<div class="wrap section cart-page">
@if($lines->isEmpty())
<section class="panel empty-cart" aria-labelledby="empty-cart-title">
    <div class="empty-cart-icon"><x-shop-icon name="cart" /></div>
    <h1 id="empty-cart-title">Vaša korpa je prazna</h1>
    <p>Izaberite igru, pretplatu ili gift karticu i dodajte je u korpu.</p>
    <a class="button" href="{{ route('catalog') }}">Pogledajte ponudu <x-shop-icon name="arrow" /></a>
</section>
@else
<h1>Vaša korpa</h1>
<div class="checkout">
<section class="panel cart-items"><div class="cart-panel-title"><h2>Stavke u korpi</h2><small>{{ $lines->sum('quantity') }} ukupno</small></div>
@foreach($lines as $line)
<div class="line"><div><a href="{{ route('product', $line->slug) }}"><strong>{{ $line->name }}</strong></a><small>{{ implode(' · ', json_decode($line->options, true)) }}</small><p>{{ \App\Shop\Catalog::money($line->price * $line->quantity) }}</p>@unless($line->can_buy)<p>Stavka trenutno nije dostupna.</p>@endunless</div>
<form class="quantity" method="post" action="{{ route('cart') }}">@csrf<input type="hidden" name="variant" value="{{ $line->id }}"><label>Količina<input name="quantity" type="number" min="1" max="20" value="{{ $line->quantity }}"></label><button class="button secondary">Sačuvajte</button><button class="text-button" name="quantity" value="0">Uklonite</button></form></div>
@endforeach
<div class="cart-total"><span>Ukupno</span><strong>{{ \App\Shop\Catalog::money($lines->sum(fn ($line) => $line->price * $line->quantity)) }}</strong></div>
</section>
<form method="post" action="{{ route('checkout') }}" class="panel form cart-checkout">@csrf<h2>Podaci za porudžbinu</h2>
@if($lines->contains('kind', 'physical'))
<label>Ime i prezime<input name="name" value="{{ old('name') }}" required autocomplete="name"></label>
@else
<p class="checkout-hint">Isporuku i uputstvo poslaćemo na Vašu email adresu nakon potvrde uplate.</p>
@endif
<label>Email adresa<input type="email" name="email" value="{{ old('email') }}" required autocomplete="email"></label>
<label>Broj telefona<input type="tel" name="phone" value="{{ old('phone') }}" required autocomplete="tel"></label>
@if($lines->contains('kind','physical'))<label>Adresa dostave<textarea name="address" required>{{ old('address') }}</textarea></label>@endif
<label>Način plaćanja<select name="payment">@if(!empty($settings['bank_account']) && !empty($settings['business_name']))<option value="bank">Uplata na račun</option>@endif<option value="contact">Dogovor putem kontakta</option></select></label>
<details class="checkout-note"><summary>Dodajte napomenu</summary><label>Napomena za prodavnicu<textarea name="note" rows="3" maxlength="1000">{{ old('note') }}</textarea></label></details>
<label class="check"><input type="checkbox" name="terms" value="1" required><span>Prihvatam <a href="{{ route('info','uslovi') }}">uslove prodaje</a>.</span></label>
<button class="button" @disabled($lines->contains(fn ($line) => !$line->can_buy))>Pošaljite porudžbinu</button>
</form>
</div>
@endif
</div>
@endsection
