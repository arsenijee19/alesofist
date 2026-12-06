<?php

namespace App\Jobs;

use App\Shop\Catalog;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

final class SendOrderNotice implements ShouldQueue, ShouldBeEncrypted
{
    use Queueable;

    public function __construct(private string $email, private string $reference, private string $token) {}

    public function handle(): void
    {
        $order = DB::table('orders')->where('reference', $this->reference)->first();
        if (!$order) {
            return;
        }

        $settings = Catalog::settings();
        $body = "Poštovani, primili smo Vašu porudžbinu {$this->reference}.\n\n";
        if ($order->payment === 'bank') {
            $body .= 'Primalac uplate: '.($settings['bank_recipient'] ?? $settings['business_name'] ?? '')."\n";
            if (filled($settings['bank_name'] ?? null)) {
                $body .= 'Banka: '.$settings['bank_name']."\n";
            }
            $body .= 'Broj računa: '.($settings['bank_account'] ?? '')."\nIznos: ".Catalog::money($order->total)."\nSvrha: Porudžbina {$this->reference}\n\n";
        }
        $body .= 'Pratite porudžbinu: '.route('order', $this->token);
        Mail::raw($body, fn ($message) => $message->to($this->email)->subject("GameStore porudžbina {$this->reference}"));
    }
}
