@extends('shop.layout')
@section('title', 'Praćenje servisa')
@section('content')
<div class="wrap section service-page">
    <section class="panel service-lookup">
        <div class="service-heading">
            <h1>Pratite servis</h1>
            <p>Unesite oznaku servisnog zahteva (SR) ili broj za praćenje iz emaila.</p>
        </div>
        <form method="post" action="{{ route('service.lookup') }}" class="form">
            @csrf
            <label>Broj za praćenje ili oznaka SR<input name="code" type="text" maxlength="32" autocomplete="off" autocapitalize="characters" spellcheck="false" placeholder="Na primer, SR-XXXXXXXXXX" value="{{ old('code') }}" required></label>
            <button class="button"><x-shop-icon name="search" /> Prikažite status</button>
        </form>
        <a class="service-lookup-back" href="{{ route('service') }}">Servis konzola</a>
    </section>
</div>
@endsection
