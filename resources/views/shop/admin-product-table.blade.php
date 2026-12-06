@if($rows->isEmpty())
<p class="operation-empty">Nema proizvoda za izabrane filtere.</p>
@else
<div class="operation-table-scroll" tabindex="0" role="region" aria-label="Tabela proizvoda">
<table class="operation-table product-operation-table">
<thead><tr><th scope="col">ID</th><th scope="col">Naziv i kategorija</th><th scope="col">Prodajna cena po varijanti</th><th scope="col">Vidljivost</th><th scope="col">Detalji</th></tr></thead>
<tbody>
@foreach($rows as $row)
@php($variantsForEdit = $quickVariants->get($row->id, collect()))
<tr @class(['is-selected'=>$product?->id === $row->id])>
    <td><strong>#{{ $row->id }}</strong>@if($row->remote_id)<small>MP {{ $row->remote_id }}</small>@endif</td>
    <td>
        <label class="quick-field"><span class="visually-hidden">Naziv za {{ $row->name }}</span>
            <input type="text" maxlength="180" required value="{{ $row->name }}" data-autosave data-endpoint="{{ route('admin.action','quick-product') }}" data-id="{{ $row->id }}" data-field="name">
            <small class="quick-feedback" role="status"></small>
        </label>
        <small>{{ $row->category_name }}</small>
    </td>
    <td>
        @if($variantsForEdit->count() > 1)<details class="quick-variants"><summary>{{ $variantsForEdit->count() }} varijanti</summary>@endif
        @forelse($variantsForEdit as $variant)
            <label class="quick-field">
                <span>{{ implode(' · ', json_decode($variant->options, true) ?: []) ?: 'Osnovna varijanta' }}</span>
                <input type="text" inputmode="decimal" data-autosave data-endpoint="{{ route('admin.action','quick-price') }}" data-id="{{ $variant->id }}"
                    value="{{ $variant->price > 0 ? number_format($variant->price / 100, 2, '.', '') : '' }}"
                    placeholder="{{ $variant->supplier_retail_price > 0 ? 'Auto: '.\App\Shop\Catalog::money((int) round($variant->supplier_retail_price * 100) + \App\Shop\VariantPricing::markup($settings)) : 'Unesi cenu u RSD' }}">
                <small class="quick-feedback" role="status"></small>
            </label>
        @empty
        <small>Nema dostupnih varijanti</small>
        @endforelse
        @if($variantsForEdit->count() > 1)</details>@endif
    </td>
    <td>
        <small class="admin-badge">{{ !$row->active ? 'Skriven' : ($row->sellable_variants ? 'U prodaji' : 'Van prodaje') }}</small>
        <label class="quick-field"><span class="visually-hidden">Vidljivost za {{ $row->name }}</span>
            <select data-autosave data-endpoint="{{ route('admin.action','quick-product') }}" data-id="{{ $row->id }}" data-field="visibility">
                @if($row->supplier === 'merchantpro')<option value="auto" @selected($row->visibility_override === null)>Prati PlayWorld</option>@endif
                <option value="show" @selected(($row->supplier === 'merchantpro' ? $row->visibility_override !== null : true) && $row->active)>Objavljen</option>
                <option value="hide" @selected(($row->supplier === 'merchantpro' ? $row->visibility_override !== null : true) && !$row->active)>Skriven</option>
            </select><small class="quick-feedback" role="status"></small>
        </label>
    </td>
    <td><a class="button secondary" href="{{ route('admin', ['section'=>'proizvodi','id'=>$row->id] + request()->only('q','category','visibility','page')) }}#izmena-proizvoda">Otvori</a></td>
</tr>
@endforeach
</tbody></table>
</div>
<p class="quick-hint">Izmene se čuvaju automatski. Prazno polje cene vraća automatski obračun.</p>
{{ $rows->links('pagination::simple-bootstrap-5') }}
@endif
