<?php

namespace App\Shop;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

final class Telegram
{
    public static function send(string $text): void
    {
        $token = config('services.telegram.token');
        $chat = config('services.telegram.chat_id');
        if (blank($token) || blank($chat)) {
            return;
        }

        try {
            Http::timeout(5)->post("https://api.telegram.org/bot{$token}/sendMessage", [
                'chat_id' => $chat,
                'text' => mb_substr($text, 0, 4000),
                'disable_web_page_preview' => true,
            ])->throw();
        } catch (\Throwable $e) {
            Log::warning('Telegram obaveštenje nije poslato: '.get_class($e));
        }
    }

    public static function newOrder(int $orderId): void
    {
        $order = \Illuminate\Support\Facades\DB::table('orders')->where('id', $orderId)->first();
        if (!$order) {
            return;
        }
        $items = \Illuminate\Support\Facades\DB::table('order_items')->where('order_id', $orderId)->orderBy('id')->get()
            ->map(function ($i) {
                $options = implode(' / ', json_decode($i->options, true) ?: []);
                return "• {$i->quantity} × {$i->name}".($options !== '' ? "\n   Tip/opcije: {$options}" : '')
                    ."\n   Cena: ".Catalog::money((int) $i->price);
            })->implode("\n");
        $text = "🛒 Nova porudžbina {$order->reference}\n\n{$items}\n\nUkupno: ".Catalog::money((int) $order->total)
            ."\nPlaćanje: ".($order->payment === 'bank' ? 'uplata na račun' : 'dogovor/kontakt')
            ."\n\nEmail: {$order->email}\nTelefon: {$order->phone}";
        foreach (['name' => 'Ime', 'address' => 'Adresa', 'note' => 'Napomena'] as $field => $label) {
            if (filled($order->$field)) {
                $text .= "\n{$label}: {$order->$field}";
            }
        }
        self::send($text);
    }

    public static function newService(string $reference, string $device, string $email, string $phone, string $name, string $description = ''): void
    {
        self::send("🔧 Novi servis {$reference}\n\nUređaj: {$device}\nOpis: {$description}\n\nIme: {$name}\nEmail: {$email}\nTelefon: {$phone}");
    }
}
