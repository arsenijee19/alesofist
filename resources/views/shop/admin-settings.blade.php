<form class="admin-settings" method="post" action="{{ route('admin.action','settings') }}">
    @csrf
    <nav class="admin-settings-nav" aria-label="Grupe podešavanja">
        <a href="#prodaja">Prodaja</a><a href="#obavestenja">Obaveštenja</a><a href="#adresa-servisa">Servis</a><a href="#sadrzaj">Sadržaj</a>
    </nav>
    <div class="admin-settings-grid">
        <fieldset class="panel admin-settings-group" id="prodaja">
            <h2>Prodaja</h2>
            <label>Naziv pravnog lica<input name="business_name" value="{{ old('business_name', $settings['business_name'] ?? '') }}"></label>
            <label>Primalac uplate<input name="bank_recipient" value="{{ old('bank_recipient', $settings['bank_recipient'] ?? '') }}"></label>
            <label>Banka<input name="bank_name" value="{{ old('bank_name', $settings['bank_name'] ?? '') }}"></label>
            <label>Broj računa<input name="bank_account" value="{{ old('bank_account', $settings['bank_account'] ?? '') }}"></label>
            <label>Fiksni dodatak na PlayWorld cenu (RSD)<input name="supplier_markup_rsd" inputmode="decimal" value="{{ old('supplier_markup_rsd', number_format(\App\Shop\VariantPricing::markup($settings) / 100, 2, '.', '')) }}"><small>Primenjuje se na uvezene varijante bez ručno unete cene.</small></label>
        </fieldset>
        <fieldset class="panel admin-settings-group" id="obavestenja">
            <h2>Obaveštenja</h2>
            <label>Email za porudžbine i servisne zahteve<input type="email" name="operations_email" value="{{ old('operations_email', $settings['operations_email'] ?? config('shop.operations_email')) }}" required></label>
            <label>Dodatni email za nove porudžbine<input type="email" name="store_orders_email" value="{{ old('store_orders_email', $settings['store_orders_email'] ?? config('shop.store_orders_email')) }}"></label>
            <label>Interni email za potvrđene uplate<input type="email" name="paid_order_notification_email" value="{{ old('paid_order_notification_email', $settings['paid_order_notification_email'] ?? '') }}"></label>
        </fieldset>
        <fieldset class="panel admin-settings-group" id="adresa-servisa">
            <h2>Adresa za prijem konzola</h2>
            <label>Primalac<input name="service_shipping_recipient" value="{{ old('service_shipping_recipient', $settings['service_shipping_recipient'] ?? '') }}"></label>
            <label>Ulica i broj<input name="service_shipping_street" value="{{ old('service_shipping_street', $settings['service_shipping_street'] ?? '') }}"></label>
            <div class="service-field-grid">
                <label>Poštanski broj<input name="service_shipping_postal" inputmode="numeric" maxlength="5" value="{{ old('service_shipping_postal', $settings['service_shipping_postal'] ?? '') }}"></label>
                <label>Grad<input name="service_shipping_city" value="{{ old('service_shipping_city', ($settings['service_shipping_city'] ?? '') ?: 'Subotica') }}"></label>
            </div>
        </fieldset>
        <fieldset class="panel admin-settings-group" id="sadrzaj">
            <h2>Sadržaj prodavnice</h2>
            <label>Naslov na početnoj<input name="hero_title" value="{{ old('hero_title', $settings['hero_title'] ?? '') }}"></label>
            <label>Opis na početnoj<input name="hero_text" value="{{ old('hero_text', $settings['hero_text'] ?? '') }}"></label>
            @foreach(['contact'=>'Kontakt','terms'=>'Uslovi prodaje','privacy'=>'Politika privatnosti','claims'=>'Reklamacije'] as $key=>$label)
            <details class="settings-copy" @if($errors->has($key)) open @endif>
                <summary>{{ $label }}</summary>
                <label>{{ $label }}<textarea name="{{ $key }}" rows="5">{{ old($key, $settings[$key] ?? '') }}</textarea></label>
            </details>
            @endforeach
        </fieldset>
    </div>
    <div class="admin-settings-actions"><button class="button">Sačuvaj postavke</button></div>
</form>
