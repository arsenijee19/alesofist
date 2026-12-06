@php
    $listRoute = ['section' => $isService ? 'servis' : 'porudzbine'];
    $filterKeys = ['q','status','from','to','sort','per_page'];
    $currentFilters = request()->only($filterKeys);
    $detailAnchor = $isService ? '#detalji-servisa' : '#detalji-porudzbine';
@endphp
<section class="panel operation-list" aria-label="{{ $isService ? 'Lista zahteva' : 'Lista porudžbina' }}">
    <div class="admin-panel-title">
        <h2>{{ $isService ? 'Servisni zahtevi' : 'Lista porudžbina' }} <small>{{ $rows->total() }} rezultata</small></h2>
    </div>
    <nav class="operation-tabs" aria-label="Brzi filteri po statusu">
        <a href="{{ route('admin', $listRoute + Arr::except($currentFilters, ['status'])) }}" @if(!request('status')) aria-current="page" @endif>
            Sve <span>{{ array_sum($statusCounts) }}</span>
        </a>
        @foreach($statuses as $value=>$label)
        @if(!empty($statusCounts[$value]) || request('status') === $value)
        <a href="{{ route('admin', $listRoute + ['status'=>$value] + $currentFilters) }}" @if(request('status') === $value) aria-current="page" @endif>
            {{ $label }} <span>{{ $statusCounts[$value] ?? 0 }}</span>
        </a>
        @endif
        @endforeach
    </nav>
    <form class="operation-filters" method="get" action="{{ route('admin', $listRoute) }}">
        <label class="operation-search">Pretraga
            <input type="search" name="q" value="{{ request('q') }}" placeholder="{{ $isService ? 'Oznaka SR, #ID, uređaj ili kupac' : 'Oznaka GS, #ID, kupac ili proizvod' }}">
        </label>
        <label>Status<select name="status"><option value="">Svi statusi</option>
            @foreach($statuses as $key=>$label)<option value="{{ $key }}" @selected(request('status') === $key)>{{ $label }}</option>@endforeach
        </select></label>
        <label>Redosled<select name="sort">
            @foreach(['newest'=>'Najnoviji','oldest'=>'Najstariji','updated'=>'Nedavno izmenjeni'] as $key=>$label)
            <option value="{{ $key }}" @selected(request('sort','newest') === $key)>{{ $label }}</option>
            @endforeach
        </select></label>
        <label>Od<input name="from" type="date" value="{{ request('from') }}"></label>
        <label>Do<input name="to" type="date" value="{{ request('to') }}"></label>
        <label>Po strani<select name="per_page">
            @foreach([20,50,100] as $size)<option value="{{ $size }}" @selected((int) request('per_page',20) === $size)>{{ $size }}</option>@endforeach
        </select></label>
        <div class="operation-filter-actions"><button class="button secondary"><x-shop-icon name="search" /> Primeni</button>
        @if(array_filter($currentFilters))<a class="text-button" href="{{ route('admin', $listRoute) }}">Poništi</a>@endif</div>
    </form>
    @if($rows->isNotEmpty())
    <div class="operation-table-scroll" tabindex="0" role="region" aria-label="Rezultati pretrage">
        <table class="operation-table">
            <thead><tr><th scope="col">Oznaka</th><th scope="col">{{ $isService ? 'Uređaj i kupac' : 'Kupac' }}</th>
                <th scope="col">Datum</th><th scope="col">Status</th>@unless($isService)<th scope="col">Iznos</th>@endunless
            </tr></thead>
            <tbody>
                @foreach($rows as $row)
                <tr @class(['is-selected'=>$activeRecord?->id === $row->id])>
                    <td><a class="operation-reference" href="{{ route('admin', $listRoute + ['id'=>$row->id] + request()->only([...$filterKeys,'page'])) }}{{ $detailAnchor }}" @if($activeRecord?->id === $row->id) aria-current="true" @endif>{{ $row->reference }}</a><small>#{{ $row->id }}</small></td>
                    <td><strong>{{ $isService ? $row->device : ($row->name ?: $row->email) }}</strong>
                        @if($isService)<small>{{ $row->name }}</small>@elseif($row->name)<small>{{ $row->email }}</small>@endif</td>
                    <td><time datetime="{{ \Illuminate\Support\Carbon::parse($row->created_at)->toAtomString() }}">{{ \Illuminate\Support\Carbon::parse($row->created_at)->timezone('Europe/Belgrade')->format('d.m.Y.') }}</time></td>
                    <td><span @class(['admin-badge','ready'=>in_array($row->status,['paid','delivered','ready','closed'],true),'attention'=>in_array($row->status,['awaiting','approval','parts'],true)])>{{ $statuses[$row->status] ?? $row->status }}</span></td>
                    @unless($isService)<td class="operation-amount">{{ \App\Shop\Catalog::money($row->total) }}</td>@endunless
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @if($rows->hasPages())
    <nav class="operation-pagination" aria-label="Stranice rezultata">
        <small>{{ $rows->firstItem() }}–{{ $rows->lastItem() }} od {{ $rows->total() }}</small>
        <div>
            @if($rows->previousPageUrl())<a class="button secondary" href="{{ $rows->previousPageUrl() }}">Prethodna</a>@endif
            <span>{{ $rows->currentPage() }} / {{ $rows->lastPage() }}</span>
            @if($rows->nextPageUrl())<a class="button secondary" href="{{ $rows->nextPageUrl() }}">Sledeća</a>@endif
        </div>
    </nav>
    @endif
    @else
    <p class="operation-empty">Nema rezultata za izabrane kriterijume.</p>
    @endif
</section>
