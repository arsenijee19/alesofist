@extends('shop.layout')
@section('title', $categoryRow->name ?? 'Prodavnica')
@section('content')
@php
    $baseUrl = \App\Shop\Collections::url($category);
    $sorts = ['name'=>'Naziv A–Z','new'=>'Najnovije','asc'=>'Cena rastuće','desc'=>'Cena opadajuće'];
    $chips = ['q' => $data['q'] ?? null, 'platform' => $fixedPlatform ? null : ($data['platform'] ?? null),
        'min' => isset($data['min']) ? 'Od '.\App\Shop\Catalog::money((int) $data['min'] * 100) : null,
        'max' => isset($data['max']) ? 'Do '.\App\Shop\Catalog::money((int) $data['max'] * 100) : null,
        'available' => !empty($data['available']) ? 'Dostupno za kupovinu' : null];
    $chips = array_filter($chips, fn ($value) => $value !== null && $value !== '');
@endphp
<div class="wrap section catalog-page">
<header class="catalog-heading"><h1>{{ $categoryRow->name ?? 'Prodavnica' }}</h1><p>{{ $products->total() }} rezultata</p></header>
<form id="catalog-filters" method="get" action="{{ $baseUrl }}">
<div class="catalog-searchbar">
    <x-shop-icon name="search" />
    <div class="catalog-search-field">
        @if($chips)
        <div class="filter-chips" aria-label="Aktivni filteri">
        @foreach($chips as $key=>$label)
        <a href="{{ \App\Shop\Collections::url($category, \Illuminate\Support\Arr::except($data, [$key])) }}" class="filter-chip" aria-label="Uklonite filter {{ $label }}">{{ $label }} <x-shop-icon name="close" /></a>
        @endforeach
        <a class="filter-clear" href="{{ $baseUrl }}">Poništi</a>
        </div>
        @endif
        <input type="search" name="q" value="{{ $data['q'] ?? '' }}" placeholder="Pretražite ovu ponudu" aria-label="Pretraga ponude">
    </div>
    <button class="button">Pretražite</button>
</div>
<div class="catalog-workspace">
    <div class="catalog-results">
        <div class="catalog-results-bar">
            <span>{{ $products->total() ? $products->firstItem().'–'.$products->lastItem().' od '.$products->total() : 'Nema rezultata' }}</span>
            <label>Sortirajte<select name="sort" data-submit-filter>@foreach($sorts as $key=>$label)<option value="{{ $key }}" @selected(($data['sort'] ?? 'name') === $key)>{{ $label }}</option>@endforeach</select></label>
        </div>
        @include('shop.grid')
        @include('shop.pagination')
    </div>
    <details class="catalog-facets" open data-responsive-filters>
        <summary><x-shop-icon name="filters" /> Filteri <span aria-hidden="true">+</span></summary>
        <div class="facets-body">
            @if(!$fixedPlatform)
            <fieldset><legend>Platforma</legend>
                <label class="facet-option"><input type="radio" name="platform" value="" @checked(empty($data['platform']))> Sve platforme</label>
                @foreach(['PS5','PS4','Xbox','PC'] as $platform)
                @php($count = ($platformCounts[$platform] ?? 0) + (in_array($platform,['PS4','PS5']) ? ($platformCounts['PS4 / PS5'] ?? 0) : 0))
                @if($count || ($data['platform'] ?? null) === $platform)
                <label class="facet-option"><input type="radio" name="platform" value="{{ $platform }}" @checked(($data['platform'] ?? null) === $platform)> {{ $platform }} <small>{{ $count }}</small></label>
                @endif
                @endforeach
            </fieldset>
            @endif
            <fieldset><legend>Cena u RSD</legend>
                <div class="facet-price">
                    <label>Od<input name="min" type="number" min="0" max="999999" inputmode="numeric" placeholder="0" value="{{ $data['min'] ?? '' }}"></label>
                    <label>Do<input name="max" type="number" min="0" max="999999" inputmode="numeric" placeholder="Bez limita" value="{{ $data['max'] ?? '' }}"></label>
                </div>
            </fieldset>
            <fieldset><legend>Dostupnost</legend>
                <label class="facet-option"><input type="checkbox" name="available" value="1" @checked(!empty($data['available']))> Samo dostupni proizvodi</label>
            </fieldset>
            <button class="button">Prikaži proizvode</button>
        </div>
    </details>
</div>
</form>
</div>
@endsection
