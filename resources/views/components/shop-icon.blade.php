@props(['name'])
@php
    $symbols = [
        'phone' => 'lucide/phone', 'sms' => 'lucide/message-square', 'viber' => 'simple-icons/viber',
        'whatsapp' => 'simple-icons/whatsapp', 'search' => 'lucide/search', 'filters' => 'lucide/sliders-horizontal',
        'dashboard' => 'lucide/layout-dashboard', 'tool' => 'lucide/wrench', 'box' => 'lucide/package',
        'layers' => 'lucide/layers', 'refresh' => 'lucide/refresh-cw', 'settings' => 'lucide/settings',
        'logout' => 'lucide/log-out', 'close' => 'lucide/x', 'cart' => 'lucide/shopping-bag', 'arrow' => 'lucide/arrow-up-right',
    ];
@endphp
<img class="shop-icon icon-{{ $name }}" src="https://api.iconify.design/{{ $symbols[$name] }}.svg?color=%23ffffff" width="18" height="18" alt="" aria-hidden="true">
