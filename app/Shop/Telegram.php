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

    public static function newOrder(string $reference, string $email, string $phone, string $total): void
    {
        self::send("🛒 Nova porudžbina\nBroj: {$reference}\nIznos: {$total}\nEmail: {$email}\nTelefon: {$phone}");
    }

    public static function newService(string $reference, string $device, string $email, string $phone, string $name): void
    {
        self::send("🔧 Novi servis\nBroj: {$reference}\nUređaj: {$device}\nIme: {$name}\nEmail: {$email}\nTelefon: {$phone}");
    }
}
