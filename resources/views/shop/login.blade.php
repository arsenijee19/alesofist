@extends('shop.layout')
@section('title','Administracija')
@section('content')
<div class="admin-login wrap section">
    <section class="panel admin-login-card">
        <a class="brand" href="{{ route('home') }}"><b class="mark" aria-hidden="true">G</b> Game<span>Store</span></a>
        <h1>Prijava u administraciju</h1>
        <form class="form" method="post">
            @csrf
            <label>Email adresa<input type="email" name="email" value="{{ old('email') }}" autocomplete="username" required></label>
            <label>Lozinka<input name="password" type="password" autocomplete="current-password" required></label>
            <button class="button">Prijavite se</button>
        </form>
        <a class="admin-login-back" href="{{ route('home') }}">Nazad u prodavnicu <x-shop-icon name="arrow" /></a>
    </section>
</div>
@endsection
