@if($products->hasPages())
<nav class="catalog-pagination" aria-label="Stranice kataloga">
    @if($products->previousPageUrl())<a class="button secondary" href="{{ $products->previousPageUrl() }}">Prethodna</a>@endif
    <span>{{ $products->currentPage() }} / {{ $products->lastPage() }}</span>
    @if($products->nextPageUrl())<a class="button secondary" href="{{ $products->nextPageUrl() }}">Sledeća</a>@endif
</nav>
@endif
