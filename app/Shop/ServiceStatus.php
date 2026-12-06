<?php

namespace App\Shop;

final class ServiceStatus
{
    public const LABELS = [
        'submitted' => 'Primljeno: servisna prijava',
        'awaiting_device' => 'Čeka prijem uređaja',
        'received' => 'Uređaj primljen',
        'diagnosis' => 'Dijagnostika',
        'approval' => 'Čeka odobrenje',
        'parts' => 'Čeka rezervni deo',
        'repair' => 'U popravci',
        'ready' => 'Spremno za preuzimanje',
        'returned' => 'Poslato kupcu',
        'closed' => 'Završeno',
    ];

    public const AFTER_RECEIPT = ['received', 'diagnosis', 'approval', 'parts', 'repair', 'ready', 'returned', 'closed'];
}
