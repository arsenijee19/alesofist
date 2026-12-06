@php
    $region = match ((string) $product->remote_id) {
        '492' => ['SAD', 'USD', 'us'], '493' => ['Ujedinjeno Kraljevstvo', 'GBP', 'uk'],
        '580' => ['Evropa', 'EUR', 'eu'], default => null,
    };
@endphp
@if($region)
<div class="gift-art gift-art-{{ $region[2] }}" aria-label="PlayStation Store, {{ $region[0] }}, {{ $region[1] }}" role="img">
    <span class="gift-art-brand">PlayStation Store</span>
    <div><strong>{{ $region[0] }}</strong><span>Dopuna novčanika</span></div>
    <small>{{ $region[1] }}</small>
</div>
@endif
