<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use RuntimeException;

final class SendDigitalDelivery implements ShouldQueue, ShouldBeEncrypted
{
    use Queueable;

    public int $tries = 3;
    public int $backoff = 60;

    public function __construct(private int $orderId) {}

    public function handle(): void
    {
        $delivery = DB::table('deliveries as d')->join('orders as o', 'o.id', '=', 'd.order_id')
            ->where('d.order_id', $this->orderId)->where('d.email_status', 'queued')->where('o.status', 'paid')
            ->first(['d.payload', 'o.email', 'o.reference']);

        if (!$delivery) {
            return;
        }

        if (!in_array(config('mail.default'), ['smtp', 'sendmail'], true) && !app()->environment('testing')) {
            throw new RuntimeException('Transport za isporuku nije podešen.');
        }

        try {
            $payload = Crypt::decryptString($delivery->payload);
            Mail::raw(
                "Poštovani, u nastavku su podaci za Vašu GameStore porudžbinu {$delivery->reference}.\n\n".$payload,
                fn ($message) => $message->to($delivery->email)->subject("GameStore | Isporuka porudžbine {$delivery->reference}"),
            );
        } catch (\Throwable) {
            // Transport errors can include private message data.
            throw new RuntimeException('Slanje digitalne isporuke nije uspelo.');
        }

        DB::transaction(function () {
            DB::table('orders')->where('id', $this->orderId)->lockForUpdate()->first();
            DB::table('deliveries')->where('order_id', $this->orderId)->where('email_status', 'queued')->update([
                'email_status' => 'sent', 'email_sent_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('orders')->where('id', $this->orderId)->where('status', 'paid')->update([
                'status' => 'delivered', 'updated_at' => now(),
            ]);
        }, 3);
    }

    public function failed(): void
    {
        DB::table('deliveries')->where('order_id', $this->orderId)->where('email_status', 'queued')
            ->update(['email_status' => 'failed', 'updated_at' => now()]);
    }
}
