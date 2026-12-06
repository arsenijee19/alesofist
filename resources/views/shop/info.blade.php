@extends('shop.layout')
@section('title', $heading)
@section('content')
<article class="wrap section readable info-page"><h1>{{ $heading }}</h1>@if($contactPage ?? false)@include('shop.contact-actions')@else<section class="panel info-panel">@foreach(preg_split('/\r?\n\s*\r?\n/', $body ?: 'Informacije trenutno nisu objavljene.') as $paragraph)<p class="copy">{{ $paragraph }}</p>@endforeach</section>@endif</article>
@endsection
