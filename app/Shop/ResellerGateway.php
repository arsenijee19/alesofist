<?php

namespace App\Shop;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

final class ResellerGateway
{
    public function procure(int $orderId): void
    {
        $token = config('services.reseller.token');
        if (!$token) {
            throw new RuntimeException('Reseller token nije podešen.');
        }
        $claim = DB::transaction(function () use ($orderId) {
            $order = DB::table('orders')->where('id', $orderId)->lockForUpdate()->first();
            if (!$order || $order->status !== 'paid' || $order->demo) {
                throw new RuntimeException('Nabavka zahteva potvrđenu stvarnu uplatu.');
            }
            $existing = DB::table('supplier_orders')->where('order_id', $orderId)->first();
            if ($existing) {
                throw new RuntimeException('Nabavka je već rezervisana. Prvo proverite status.');
            }
            $lines = DB::table('order_items as i')->join('variants as v', 'v.id', '=', 'i.variant_id')
                ->join('products as p', 'p.id', '=', 'v.product_id')->where('i.order_id', $orderId)
                ->where('p.supplier', 'merchantpro')->get(['p.remote_id as product_id', 'v.remote_id as variant_id', 'i.quantity', 'i.price', 'v.cost', 'v.available', 'v.active']);
            if ($lines->isEmpty() || $lines->contains(fn ($line) => !$line->available || !$line->active || $line->cost === null || $line->cost > $line->price)) {
                throw new RuntimeException('Proverite dostupnost, nabavne cene i profitabilnost.');
            }
            if ($lines->contains(fn ($line) => str_starts_with((string) $line->variant_id, 'opt-'))) {
                throw new RuntimeException('Ova PlayWorld opcija zahteva ručnu dobavljačku obradu.');
            }
            $key = (string) Str::uuid();
            DB::table('supplier_orders')->insert(['order_id' => $orderId, 'request_key' => $key, 'status' => 'sending', 'created_at' => now(), 'updated_at' => now()]);
            return ['key' => $key, 'lines' => $lines->map(fn ($line) => [
                'product_id' => $line->product_id, 'variant_id' => $line->variant_id === 'base' ? null : $line->variant_id,
                'quantity' => $line->quantity, 'max_unit_cost_minor' => $line->cost,
            ])->all()];
        }, 3);

        try {
            $result = Http::withToken($token)->acceptJson()->withoutRedirecting()->timeout(12)
                ->withHeaders(['Idempotency-Key' => $claim['key']])
                ->post('https://reseller.playworld.rs/v1/orders', ['currency' => 'RSD', 'items' => $claim['lines']]);
            $remote = $result->json('id');
            if (!$result->successful() || !is_string($remote) || !preg_match('/^[A-Za-z0-9_-]{1,100}$/D', $remote)) {
                throw new RuntimeException('Status dobavljačke porudžbine zahteva proveru.');
            }
            DB::table('supplier_orders')->where('order_id', $orderId)->update(['remote_id' => $remote, 'status' => 'submitted', 'updated_at' => now()]);
        } catch (\Throwable) {
            DB::table('supplier_orders')->where('order_id', $orderId)->update(['status' => 'reconcile', 'updated_at' => now()]);
            throw new RuntimeException('Ishod nabavke nije potvrđen. Proverite dobavljačku evidenciju.');
        }
    }

    public function refresh(int $orderId): string
    {
        $token = config('services.reseller.token');
        $stored = DB::table('supplier_orders')->where('order_id', $orderId)->first();
        if (!$token || !$stored) {
            throw new RuntimeException('Nabavka ili reseller token nisu podešeni.');
        }
        $result = Http::withToken($token)->acceptJson()->withoutRedirecting()->timeout(12)
            ->get('https://reseller.playworld.rs/v1/orders/by-key/'.$stored->request_key);
        $state = $result->json('status');
        $remote = $result->json('id');
        if (!$result->successful() || !in_array($state, ['submitted', 'processing', 'fulfilled', 'rejected'], true)
            || !is_string($remote) || !preg_match('/^[A-Za-z0-9_-]{1,100}$/D', $remote)
            || ($stored->remote_id && $stored->remote_id !== $remote)) {
            throw new RuntimeException('Dobavljač nije potvrdio status.');
        }
        DB::table('supplier_orders')->where('order_id', $orderId)->whereNotIn('status', ['fulfilled', 'rejected'])
            ->update(['remote_id' => $remote, 'status' => $state, 'updated_at' => now()]);
        return $state;
    }
}
