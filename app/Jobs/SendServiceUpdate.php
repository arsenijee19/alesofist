<?php

namespace App\Jobs;

use App\Shop\ServiceStatus;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use RuntimeException;

final class SendServiceUpdate implements ShouldQueue, ShouldBeEncrypted
{
    use Queueable;

    public int $tries = 3;
    public int $backoff = 60;

    public function __construct(private int $updateId, private ?string $code = null) {}

    public function handle(): void
    {
        $event = DB::table('service_updates as u')->join('service_requests as s', 's.id', '=', 'u.service_request_id')
            ->where('u.id', $this->updateId)->first(['u.status', 'u.message', 's.reference', 's.email']);
        if (!$event) {
            return;
        }
        if (!in_array(config('mail.default'), ['smtp', 'sendmail'], true) && !app()->environment('testing')) {
            throw new RuntimeException('Email transport za servis nije podešen.');
        }

        $subject = $this->code ? 'GameStore | Uređaj primljen' : 'GameStore | Novosti o servisu';
        $body = "Poštovani,\n\nServisni zahtev: {$event->reference}\nStatus: ".ServiceStatus::LABELS[$event->status];
        if ($event->message) {
            $body .= "\n\nPoruka servisera:\n".$event->message;
        }
        if ($this->code) {
            $body .= "\n\nBroj za praćenje: ".implode(' ', str_split($this->code, 4))
                ."\nDirektan link: ".route('service.track', $this->code);
        }
        $body .= "\n\nPratite status po oznaci {$event->reference}: ".route('service.lookup');
        try {
            $sent = Mail::raw($body, fn ($message) =>
                $message->to($event->email)->subject("$subject {$event->reference}"));
            if ($sent === null) {
                throw new RuntimeException('Transport nije prihvatio poruku.');
            }
        } catch (\Throwable) {
            throw new RuntimeException('Slanje servisnog obaveštenja nije uspelo.');
        }
    }
}
