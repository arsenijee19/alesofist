<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use RuntimeException;

final class SendPaidOrderNotice implements ShouldQueue, ShouldBeEncrypted
{
    use Queueable;

    public int $tries = 3;
    public int $backoff = 60;

    private string $event = 'paid';

    public function __construct(private int $orderId, private string|array $recipient, string $event = 'paid')
    {
        $this->event = $event;
    }

    public function handle(): void
    {
        if ($this->event === 'service') {
            $this->sendService();
            return;
        }

        $query = DB::table('orders')->where('id', $this->orderId);
        if ($this->event === 'paid') {
            $query->whereIn('status', ['paid', 'delivered']);
        }
        $order = $query->first(['id', 'reference']);

        if (!$order) {
            return;
        }

        $lines = DB::table('order_items as i')
            ->join('variants as v', 'v.id', '=', 'i.variant_id')
            ->join('products as p', 'p.id', '=', 'v.product_id')
            ->where('i.order_id', $order->id)
            ->orderBy('i.id')
            ->get(['i.name', 'i.options', 'i.quantity', 'p.remote_id as product_id', 'v.remote_id as variant_id'])
            ->map(function ($item) {
                $options = implode(' / ', json_decode($item->options, true) ?: []);
                $variant = $options === '' ? '' : ' · '.$options;
                $supplier = $item->product_id
                    ? " [PlayWorld proizvod {$item->product_id}, varijanta ".($item->variant_id ?: 'osnovna').']'
                    : '';
                return "{$item->quantity} × {$item->name}{$variant}{$supplier}";
            });

        $url = rtrim(config('app.url'), '/').route('admin', [
            'section' => 'porudzbine', 'id' => $order->id,
        ], absolute: false);
        $new = $this->event === 'new';
        $intro = $new ? 'Primljena je nova GameStore porudžbina' : 'Potvrđena je uplata za porudžbinu';
        $subject = $new ? 'Nova GameStore porudžbina' : 'GameStore | Potvrđena uplata';
        $body = "$intro {$order->reference}.\n\n"
            .$lines->implode("\n")."\n\nOtvorite porudžbinu za obradu:\n".$url;
        $this->send("$subject {$order->reference}", $body);
    }

    private function sendService(): void
    {
        $service = DB::table('service_requests')->where('id', $this->orderId)->first(['reference', 'device']);
        if (!$service) {
            return;
        }

        $url = rtrim(config('app.url'), '/').route('admin', ['section' => 'servis'], absolute: false);
        $this->send("Novi GameStore servisni zahtev {$service->reference}",
            "Primljen je novi servisni zahtev {$service->reference}.\nUređaj: {$service->device}\n\nOtvorite servisne zahteve:\n".$url);
    }

    private function send(string $subject, string $body): void
    {
        if (!in_array(config('mail.default'), ['smtp', 'sendmail'], true) && !app()->environment('testing')) {
            throw new RuntimeException('Email transport za obaveštenje nije podešen.');
        }

        try {
            Mail::raw($body, fn ($message) => $message->to($this->recipient)->subject($subject));
        } catch (\Throwable) {
            throw new RuntimeException('Slanje internog obaveštenja nije uspelo.');
        }
    }
}
