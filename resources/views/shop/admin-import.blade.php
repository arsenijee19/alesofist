<div class="admin-integration-grid">
<section class="panel admin-settings-group">
    <div class="admin-panel-title"><h2>PlayWorld API</h2><span @class(['admin-badge','ready'=>$configured])>{{ $configured ? 'Podešeno' : 'Čeka podešavanje' }}</span></div>
    <p>{{ $configured ? 'Proverite da li prodavnica može da pristupi dobavljačkom katalogu.' : 'Za pristup podesite MERCHANTPRO_KEY i MERCHANTPRO_SECRET u privatnom .env fajlu.' }}</p>
    <form method="post" action="{{ route('admin.action','connection') }}">
        @csrf
        <button class="button secondary" @disabled(!$configured)><x-shop-icon name="refresh" /> Testiraj konekciju</button>
    </form>
</section>
<section class="panel admin-settings-group">
    <h2>Uvoz proizvoda</h2>
    <form class="form" method="post" action="{{ route('admin.action','import') }}">
        @csrf
        <label>MerchantPro ID proizvoda<input type="number" min="1" name="remote_id" required value="{{ old('remote_id') }}"></label>
        <div class="service-field-grid">
            <label>Platforma<input name="platform" required value="{{ old('platform') }}" placeholder="Na primer, PS5"></label>
            <label>Tip proizvoda<select name="kind">
                @foreach(\App\Shop\Catalog::KINDS as $key=>$label)<option value="{{ $key }}" @selected(old('kind') === $key)>{{ $label }}</option>@endforeach
            </select></label>
        </div>
        <small>Kategorija se preuzima automatski sa PlayWorld-a.</small>
        <div><button class="button" @disabled(!$configured)>Uvezi proizvod i varijante</button></div>
    </form>
</section>
</div>
