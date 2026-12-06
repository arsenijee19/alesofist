@extends('shop.layout')
@section('title', 'Administracija')
@section('content')
<div class="admin-shell">
@php
    $navGroups = ['Radni prostor' => ['pregled', 'porudzbine', 'servis'], 'Katalog' => ['proizvodi', 'kategorije'], 'Sistem' => ['uvoz', 'podesavanja']];
    $sectionIcons = ['pregled'=>'dashboard','porudzbine'=>'cart','servis'=>'tool','proizvodi'=>'box','kategorije'=>'layers','uvoz'=>'refresh','podesavanja'=>'settings'];
@endphp
<aside class="admin-sidebar">
    <a class="brand" href="{{ route('admin') }}"><img class="mark-logo" src="{{ asset('assets/icon-64.png') }}" alt="" width="32" height="32"> Game<span>Store</span></a>
    <nav class="admin-nav" aria-label="Administracija">
        @foreach($navGroups as $group => $keys)
        <div class="admin-nav-group" role="group" aria-label="{{ $group }}">
            <small>{{ $group }}</small>
            @foreach($keys as $key)
            <a @class(['current' => $key === $section]) @if($key === $section) aria-current="page" @endif href="{{ route('admin', $key) }}">
                <x-shop-icon :name="$sectionIcons[$key]" /> <span>{{ $sections[$key] }}</span>
            </a>
            @endforeach
        </div>
        @endforeach
    </nav>
    <a class="admin-store-link" href="{{ route('home') }}">Otvori prodavnicu <x-shop-icon name="arrow" /></a>
</aside>
<div class="admin-workspace">
    <header class="admin-heading">
        <div><small>Administracija</small><h1>{{ $sections[$section] }}</h1></div>
        <form method="post" action="{{ route('admin.action','logout') }}">@csrf
            <button class="button secondary"><x-shop-icon name="logout" /> Odjava</button>
        </form>
    </header>
    @include('shop.notices')
@if($section === 'pregled')
@php($metricLinks = [['proizvodi'], ['porudzbine'], ['section'=>'porudzbine','status'=>'awaiting'], ['servis']])
<div class="admin-metrics">@foreach($metrics as $label=>$value)
<a class="panel admin-metric" href="{{ route('admin', $metricLinks[$loop->index]) }}">
    <span>{{ $label }} <x-shop-icon name="arrow" /></span><strong>{{ $value }}</strong>
</a>
@endforeach</div>
<div class="admin-dashboard-grid">
<section class="panel admin-readiness"><h2>Postavke za pokretanje</h2>
<ul>
@foreach([
    'Poručivanje u produkciji' => config('shop.accept_orders'),
    'Uslovi prodaje' => filled($settings['terms'] ?? null),
    'Email transport' => in_array(config('mail.default'), ['smtp', 'sendmail'], true),
    'MerchantPro kredencijali' => config('services.merchantpro.key') && config('services.merchantpro.secret'),
    'PlayWorld reseller token' => filled(config('services.reseller.token')),
] as $label => $ready)
<li><span>{{ $label }}</span><span class="admin-state" data-ready="{{ $ready ? 'yes' : 'no' }}">{{ $ready ? 'Podešeno' : 'Nije podešeno' }}</span></li>
@endforeach
</ul>
<form class="admin-tools" method="post" action="{{ route('admin.action','test-email') }}">@csrf
<button class="button secondary" @disabled(!in_array(config('mail.default'), ['smtp','sendmail'], true))>Pošalji probni email administratoru</button>
<a class="button secondary" href="{{ route('admin','uvoz') }}">Otvori MerchantPro povezivanje</a>
</form>
</section>
<section class="panel admin-finances"><h2>Potvrđene i isporučene porudžbine</h2>
<dl><div><dt>Promet</dt><dd>{{ \App\Shop\Catalog::money((int) $financials->revenue) }}</dd></div>
<div><dt>Razlika u ceni za stavke sa evidentiranom nabavkom</dt><dd>{{ \App\Shop\Catalog::money((int) $financials->margin) }}</dd></div></dl></section>
</div>
@elseif($section === 'proizvodi')
<div class="admin-columns order-workspace product-admin-workspace">
<section class="panel admin-catalog">
<div class="admin-panel-title"><h2>Katalog <small>{{ $rows->total() }} proizvoda</small></h2><a class="button secondary" href="{{ route('admin',['section'=>'proizvodi','new'=>1]) }}#izmena-proizvoda">Novi proizvod</a></div>
<form action="{{ route('admin','proizvodi') }}" class="admin-filters" method="get">
<label>Pretraga<input type="search" name="q" placeholder="Naziv, #ID ili MerchantPro ID" value="{{ request('q') }}"></label>
<label>Kategorija<select name="category"><option value="">Sve kategorije</option>@foreach($categories as $category)<option value="{{ $category->id }}" @selected((string)$category->id === request('category'))>{{ $category->name }}</option>@endforeach</select></label>
<label>Vidljivost<select name="visibility"><option value="">Svi statusi</option><option value="active" @selected(request('visibility') === 'active')>Objavljeni</option><option value="hidden" @selected(request('visibility') === 'hidden')>Skriveni</option></select></label>
<button class="button secondary">Primeni</button>
</form>
@include('shop.admin-product-table')
</section>
@if($product || request()->boolean('new'))
<form id="izmena-proizvoda" class="panel form" method="post" action="{{ route('admin.action','product') }}">@csrf
<h2>{{ $product ? 'Izmeni proizvod' : 'Novi proizvod' }}</h2>
<input type="hidden" name="id" value="{{ $product->id ?? 0 }}">
<label>Naziv<input name="name" required value="{{ old('name',$product->name ?? '') }}"></label>
<label>URL slug<input name="slug" required value="{{ old('slug',$product->slug ?? '') }}"></label>
@if(($product->supplier ?? null) === 'merchantpro')
<input type="hidden" name="category_id" value="{{ $product->category_id }}">
<label>Kategorija sa PlayWorld-a<input readonly value="{{ $categories->firstWhere('id', $product->category_id)?->name }}"></label>
@else
<label>Kategorija<select name="category_id" required>@foreach($categories as $category)<option value="{{ $category->id }}" @selected(($product->category_id ?? null) === $category->id)>{{ $category->name }}</option>@endforeach</select></label>
@endif
<label>Platforma<input name="platform" required value="{{ $product->platform ?? '' }}"></label>
<label>Tip proizvoda<select name="kind">@foreach(\App\Shop\Catalog::KINDS as $key=>$label)<option value="{{ $key }}" @selected(($product->kind ?? '') === $key)>{{ $label }}</option>@endforeach</select></label>
<label>Opis<textarea name="description">{{ $product->description ?? '' }}</textarea></label>
<label>HTTPS adresa slike<input type="url" name="image" value="{{ $product->image ?? '' }}"></label>
@if(($product->supplier ?? null) === 'merchantpro')
<label>Vidljivost<select name="visibility_mode"><option value="auto" @selected($product->visibility_override === null)>Prati PlayWorld</option><option value="show" @selected($product->visibility_override !== null && (bool) $product->visibility_override)>Objavi</option><option value="hide" @selected($product->visibility_override !== null && !(bool) $product->visibility_override)>Sakrij</option></select></label>
@else
<label class="check"><input type="checkbox" name="active" value="1" @checked($product->active ?? false)> Prikaži u prodavnici</label>
@endif
<button class="button">Sačuvaj proizvod</button></form>
@endif
</div>
@if($product)
<h2>Varijante</h2>
<div class="grid variant-admin">
@foreach($product->supplier ? $variants : $variants->push(null) as $variant)
<form class="panel form" data-pricing method="post" action="{{ route('admin.action','variant') }}">@csrf
<h3>{{ $variant ? (implode(' / ',json_decode($variant->options,true)) ?: 'Osnovna varijanta') : 'Nova varijanta' }}</h3>
<input type="hidden" name="id" value="{{ $variant->id ?? 0 }}"><input type="hidden" name="product_id" value="{{ $product->id }}">
@if(!$product->supplier)
<label>SKU<input name="sku" value="{{ $variant->sku ?? '' }}"></label>
<label>Atributi (JSON)<textarea name="options" placeholder='{"Izdanje":"Standard"}'>{{ $variant && $variant->options !== '[]' ? $variant->options : '{}' }}</textarea></label>
<label>Zaliha<input name="stock" type="number" min="0" value="{{ $variant->stock ?? '' }}"></label>
<label class="check"><input type="checkbox" name="available" value="1" @checked($variant->available ?? true)> Dostupno</label>
@endif
@if(isset($variant->supplier_retail_price))
<small>Maloprodajna cena iz MerchantPro: {{ number_format((float) $variant->supplier_retail_price, 2, ',', '.') }} RSD</small>
@endif
<label>Ručna cena (RSD)<input name="price" inputmode="decimal" value="{{ $variant ? number_format($variant->price / 100,2,'.','') : '' }}"></label>
<label>Nabavna cena (RSD)<input name="cost" inputmode="decimal" value="{{ isset($variant->cost) ? number_format($variant->cost / 100,2,'.','') : '' }}"></label>
<label>Procentualni dodatak (100 = 1%)<input name="markup_bps" type="number" min="0" value="{{ $variant->markup_bps ?? '' }}"></label>
<label>Fiksni dodatak (RSD)<input name="markup_fixed" inputmode="decimal" value="{{ $variant ? number_format($variant->markup_fixed / 100,2,'.','') : '' }}"></label>
<output class="copy" aria-live="polite"></output>
<label class="check"><input type="checkbox" name="active" value="1" @checked($variant->active ?? true)> Aktivna varijanta</label>
<button class="button secondary">Sačuvaj varijantu</button></form>
@endforeach
</div>
@endif
@elseif($section === 'kategorije')
<div class="grid variant-admin">@foreach($rows->push(null) as $row)
<form method="post" class="panel form" action="{{ route('admin.action','category') }}">@csrf
<h3>{{ $row->name ?? 'Nova kategorija' }}</h3><input type="hidden" name="id" value="{{ $row->id ?? 0 }}">
<label>Naziv<input name="name" required value="{{ $row->name ?? '' }}"></label><label>URL slug<input name="slug" required value="{{ $row->slug ?? '' }}"></label>
<label class="check"><input type="checkbox" name="active" value="1" @checked($row->active ?? true)> Aktivna</label><button class="button secondary">Sačuvaj</button></form>
@endforeach</div>
@elseif($section === 'porudzbine')
@php($statuses = ['awaiting'=>'Čeka uplatu','contact'=>'Čeka dogovor','paid'=>'Plaćeno','cancelled'=>'Otkazano','delivered'=>'Isporučeno'])
<div @class(['admin-columns order-workspace', 'is-list-only' => !$order])>
@include('shop.admin-operations-list', ['activeRecord' => $order, 'isService' => false])
@if($order)
<div id="detalji-porudzbine" class="order-detail-stack">
<a class="admin-list-back" href="{{ route('admin', ['section' => 'porudzbine'] + request()->except('id')) }}">← Nazad na listu</a>
<section class="panel">
<div class="admin-panel-title"><h2>{{ $order->reference }}<small>{{ \Illuminate\Support\Carbon::parse($order->created_at)->timezone('Europe/Belgrade')->format('d.m.Y. H:i') }}</small></h2><span class="admin-badge">{{ $statuses[$order->status] }}</span></div>
<div class="order-contact-actions"><a class="button secondary" href="mailto:{{ $order->email }}">Email kupcu</a><a class="button secondary" href="tel:{{ preg_replace('/[^+0-9]/', '', $order->phone) }}">Pozovi kupca</a></div>
<dl class="order-contact">
<dt>Email</dt><dd>{{ $order->email }}</dd>
<dt>Telefon</dt><dd>{{ $order->phone }}</dd>
@if(filled($order->name))<dt>Primalac</dt><dd>{{ $order->name }}</dd>@endif
@if(filled($order->address))<dt>Adresa</dt><dd>{{ $order->address }}</dd>@endif
<dt>Plaćanje</dt><dd>{{ $order->payment === 'bank' ? 'Uplata na račun' : 'Dogovor putem kontakta' }}</dd>
</dl>
@if(filled($order->note))<p class="copy"><strong>Napomena uz porudžbinu</strong><br>{{ $order->note }}</p>@endif
<details class="order-edit"><summary>Izmeni podatke porudžbine</summary>
<form class="form" method="post" action="{{ route('admin.action','order-details') }}">@csrf<input type="hidden" name="id" value="{{ $order->id }}">
<div class="order-form-grid"><label>Ime primaoca<input name="name" value="{{ $order->name }}"></label><label>Email<input type="email" name="email" value="{{ $order->email }}" required></label><label>Telefon<input type="tel" name="phone" value="{{ $order->phone }}" required></label><label>Adresa<input name="address" value="{{ $order->address }}"></label></div>
<label>Napomena uz porudžbinu<textarea name="note" rows="3">{{ $order->note }}</textarea></label><button class="button secondary">Sačuvaj podatke</button></form>
</details>
</section>
<section class="panel"><h2>Stavke i obrada</h2>
@foreach($items as $item)<div class="line"><span>{{ $item->name }} × {{ $item->quantity }}<small>{{ implode(' · ',json_decode($item->options,true)) }}</small></span><strong>{{ \App\Shop\Catalog::money($item->price * $item->quantity) }}</strong></div>@endforeach
<div class="order-total"><span>Ukupno</span><strong>{{ \App\Shop\Catalog::money($order->total) }}</strong></div>
<form class="form order-status-form" method="post" action="{{ route('admin.action','order') }}">@csrf<input type="hidden" name="id" value="{{ $order->id }}">
@if(in_array($order->status,['awaiting','contact']))
<button class="button" name="status" value="paid">Potvrdi uplatu</button><button class="button secondary" name="status" value="cancelled">Otkaži porudžbinu</button>
@elseif($order->status === 'paid')
@if($items->contains(fn ($item) => !in_array($item->kind, ['physical', 'service'], true)))
@if(($deliveryState->email_status ?? null) === 'queued')
<p role="status">Digitalna isporuka čeka slanje na {{ $order->email }}.</p>
@elseif(($deliveryState->email_status ?? null) === 'failed')
<p role="status">Slanje emaila nije uspelo. Proverite email transport pre ponovnog pokušaja.</p>
<button class="button" name="status" value="delivered">Ponovi slanje emaila</button>
@else
<label>Sadržaj digitalne isporuke<textarea name="delivery" rows="6" required></textarea></label>
<button class="button" name="status" value="delivered">Pošalji na email kupca</button>
@endif
@else
<button class="button" name="status" value="delivered">Označi kao isporučeno</button>
@endif
@elseif($deliveryState?->email_sent_at)
<p>Email poslat {{ \Illuminate\Support\Carbon::parse($deliveryState->email_sent_at)->timezone('Europe/Belgrade')->format('d.m.Y. H:i') }}.</p>
@endif
</form>
@if($order->status === 'paid' && config('services.reseller.token'))
<form class="form" method="post" action="{{ route('admin.action', $procurement ? 'procurement-status' : 'procure') }}">@csrf
<input type="hidden" name="id" value="{{ $order->id }}">
@if($procurement)<p>Status nabavke: {{ $procurement->status }}</p>@endif
<button class="button secondary">{{ $procurement ? 'Proveri status nabavke' : 'Pokreni dobavljačku nabavku' }}</button></form>
@endif
</section>
<section class="panel"><h2>Interne beleške</h2>
@forelse($internalNotes as $note)
<article class="order-note-entry"><small>{{ $note->name }} · {{ \Illuminate\Support\Carbon::parse($note->created_at)->timezone('Europe/Belgrade')->format('d.m.Y. H:i') }}</small><p class="copy">{{ $note->body }}</p></article>
@empty<p>Još nema internih beleški.</p>@endforelse
<form class="form" method="post" action="{{ route('admin.action','order-note') }}">@csrf<input type="hidden" name="id" value="{{ $order->id }}">
<label>Nova interna beleška<textarea name="internal_note" rows="3" maxlength="3000" required></textarea></label>
<button class="button secondary">Dodaj belešku</button></form></section>
</div>@endif</div>
@elseif($section === 'servis')
@php($serviceStatuses = \App\Shop\ServiceStatus::LABELS)
<div @class(['admin-columns order-workspace service-admin-workspace', 'is-list-only' => !$serviceCase])>
@include('shop.admin-operations-list', ['activeRecord' => $serviceCase, 'isService' => true, 'statuses' => $serviceStatuses])
@if($serviceCase)
<div id="detalji-servisa" class="order-detail-stack">
<a class="admin-list-back" href="{{ route('admin', ['section' => 'servis'] + request()->except('id')) }}">← Nazad na listu</a>
    <section class="panel service-case-header">
        <div class="service-case-title">
            <div><small>Servisni zahtev</small><h2>{{ $serviceCase->device }}</h2></div>
            <span @class(['admin-badge', 'ready' => filled($serviceCase->received_at)])>{{ $serviceStatuses[$serviceCase->status] ?? $serviceCase->status }}</span>
        </div>
        <div class="service-case-reference">
            <div><small>{{ $serviceCase->received_at ? 'Oznaka za praćenje' : 'Oznaka zahteva' }}</small><strong>{{ $serviceCase->reference }}</strong></div>
            @if($serviceCase->received_at)
            <a class="button secondary" href="{{ route('service.track', $serviceCase->reference) }}" target="_blank" rel="noopener">Otvori praćenje <x-shop-icon name="arrow" /></a>
            @endif
        </div>
        <dl class="service-case-contact"><div><dt>Kupac</dt><dd>{{ $serviceCase->name }}</dd></div>
        <div><dt>Email</dt><dd>{{ $serviceCase->email }}</dd></div>
        <div><dt>Telefon</dt><dd>{{ $serviceCase->phone }}</dd></div></dl>
        <div class="service-case-description"><small>Prijavljeni kvar</small><p class="copy">{{ $serviceCase->description }}</p></div>
        <div class="order-contact-actions">
            <a class="button secondary" href="mailto:{{ $serviceCase->email }}"><x-shop-icon name="sms" /> Email kupcu</a>
            <a class="button secondary" href="tel:{{ preg_replace('/[^+0-9]/', '', $serviceCase->phone) }}"><x-shop-icon name="phone" /> Pozovi kupca</a>
            @unless($serviceCase->received_at)
            <form method="post" action="{{ route('admin.action','service-send-address') }}">@csrf
                <input type="hidden" name="id" value="{{ $serviceCase->id }}"><button class="button secondary">Pošalji adresu za slanje</button>
            </form>
            @endunless
        </div>
        @if($serviceCase->address_sent_at)
        <small>Poslednje slanje: {{ \Illuminate\Support\Carbon::parse($serviceCase->address_sent_at)->timezone('Europe/Belgrade')->format('d.m.Y. H:i') }}</small>
        @endif
    </section>
    <section class="panel">
        <h2>{{ $serviceCase->received_at ? 'Ažuriraj servis' : 'Prijem uređaja' }}</h2>
        @if($serviceCase->received_at)
        <form class="form service-update-form" method="post" action="{{ route('admin.action','service') }}">@csrf
            <input type="hidden" name="id" value="{{ $serviceCase->id }}">
            <label>Status<select name="status">@foreach(\App\Shop\ServiceStatus::AFTER_RECEIPT as $key)
                <option value="{{ $key }}" @selected($serviceCase->status === $key)>{{ $serviceStatuses[$key] }}</option>
            @endforeach</select></label>
            <label>Poruka kupcu<textarea name="message" rows="3" maxlength="3000" placeholder="Na primer, procena popravke je 7 dana.">{{ old('message') }}</textarea></label>
            <button class="button">Sačuvaj i obavesti kupca</button>
        </form>
        @else
        <p>Potvrda prijema otvara praćenje i šalje kupcu broj i privatni link.</p>
        <form class="form service-update-form" method="post" action="{{ route('admin.action','service') }}">@csrf
            <input type="hidden" name="id" value="{{ $serviceCase->id }}">
            <label>Poruka uz potvrdu prijema<textarea name="message" rows="3" maxlength="3000" placeholder="Na primer, javićemo se nakon dijagnostike.">{{ old('message') }}</textarea></label>
            <button class="button" name="status" value="received">Potvrdi prijem uređaja</button>
        </form>
        @if($serviceCase->status === 'submitted')
        <form class="service-shipping-action" method="post" action="{{ route('admin.action','service') }}">@csrf
            <input type="hidden" name="id" value="{{ $serviceCase->id }}">
            <button class="button secondary" name="status" value="awaiting_device">Označi da se čeka uređaj</button>
        </form>
        @endif
        @endif
    </section>
    @if($serviceUpdates->isNotEmpty())
    <section class="panel"><h2>Istorija za kupca</h2>
        @foreach($serviceUpdates as $update)
        <article class="order-note-entry"><strong>{{ $serviceStatuses[$update->status] }}</strong>
            <small>{{ \Illuminate\Support\Carbon::parse($update->created_at)->timezone('Europe/Belgrade')->format('d.m.Y. H:i') }}</small>
            @if(filled($update->message))<p class="copy">{{ $update->message }}</p>@endif
        </article>
        @endforeach
    </section>
    @endif
</div>
@endif
</div>
@elseif($section === 'uvoz')
@include('shop.admin-import')
@else
@include('shop.admin-settings')
@endif
</div>
</div>
@endsection
