@extends('shop.layout')
@section('title', 'Servis konzola')
@section('content')
<div class="wrap section service-page">
    @if(isset($service))
    <section class="panel service-tracking">
        <div class="service-heading"><h1>Servisni zahtev {{ $service->reference }}</h1>
            <span class="status">{{ \App\Shop\ServiceStatus::LABELS[$service->status] }}</span>
        </div>
        <dl class="order-contact"><dt>Uređaj</dt><dd>{{ $service->device }}</dd></dl>
        @unless($service->received_at)
        <p>Kada potvrdimo prijem uređaja, poslaćemo Vam broj za praćenje na email.</p>
        @endunless
        @if($serviceUpdates->isNotEmpty())
        <div class="service-timeline"><h2>Tok servisa</h2>
            @foreach($serviceUpdates as $update)
            <article class="service-timeline-event">
                <strong>{{ \App\Shop\ServiceStatus::LABELS[$update->status] }}</strong>
                <small>{{ \Illuminate\Support\Carbon::parse($update->created_at)->timezone('Europe/Belgrade')->format('d.m.Y. H:i') }}</small>
                @if(filled($update->message))<p class="copy">{{ $update->message }}</p>@endif
            </article>
            @endforeach
        </div>
        @endif
    </section>
    @else
    <header class="service-heading">
        <h1>Servis konzola i kontrolera</h1>
        <p>Unesite model uređaja i opišite kvar.</p>
        <a class="button secondary" href="{{ route('service.lookup') }}">Pratite servis</a>
    </header>
    <div class="service-workspace">
        <form method="post" class="panel form service-form" action="{{ route('service') }}">
            @csrf
            <fieldset>
                <legend>Uređaj i kvar</legend>
                <label>Model uređaja<input name="device" required maxlength="120" placeholder="Na primer, PlayStation 5" value="{{ old('device') }}"></label>
                <label>Opis kvara<textarea name="description" required rows="5" maxlength="2000" placeholder="Opišite šta se dešava i kada se problem javlja.">{{ old('description') }}</textarea></label>
            </fieldset>
            <fieldset>
                <legend>Kontakt podaci</legend>
                <label>Ime i prezime<input name="name" required maxlength="120" autocomplete="name" value="{{ old('name') }}"></label>
                <div class="service-field-grid">
                    <label>Email adresa<input name="email" type="email" required maxlength="190" autocomplete="email" value="{{ old('email') }}"></label>
                    <label>Broj telefona<input name="phone" type="tel" required maxlength="40" autocomplete="tel" value="{{ old('phone') }}"></label>
                </div>
            </fieldset>
            <div class="service-submit"><button class="button">Pošaljite servisni zahtev <x-shop-icon name="arrow" /></button></div>
        </form>
        <aside class="panel service-aside">
            <h2>Kontakt za servis</h2>
            <a class="service-number" href="tel:+381644671806">+381 64 467 1806</a>
            <div class="service-contact-links">
                <a class="button secondary" href="tel:+381644671806"><x-shop-icon name="phone" /> Pozovite</a>
                <a class="button secondary" href="viber://chat?number=%2B381644671806"><x-shop-icon name="viber" /> Viber</a>
                <a class="button secondary" href="https://wa.me/381644671806"><x-shop-icon name="whatsapp" /> WhatsApp</a>
            </div>
        </aside>
    </div>
    @endif
</div>
@endsection
