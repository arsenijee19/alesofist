<?php

namespace App\Shop;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

final class MerchantPro
{
    public function get(string $resource, array $query = [], bool $retryRateLimit = false): array
    {
        if (!preg_match('~^(products|categories|orders)(/[1-9][0-9]*)?$~D', $resource)) {
            throw new RuntimeException('Nepodržan API resurs.');
        }
        $key = config('services.merchantpro.key');
        $secret = config('services.merchantpro.secret');
        if (!$key || !$secret) {
            throw new RuntimeException('MerchantPro pristup nije podešen.');
        }
        for ($attempt = 0; ; $attempt++) {
            $result = Http::withBasicAuth($key, $secret)->acceptJson()
                ->withoutRedirecting()->connectTimeout(4)->timeout(12)
                ->get('https://www.playworld.rs/api/v2/'.$resource, $query);
            if (!$retryRateLimit || $result->status() !== 429 || $attempt >= 3) {
                break;
            }

            $retryAfter = trim((string) $result->header('Retry-After'));
            $seconds = ctype_digit($retryAfter)
                ? (int) $retryAfter
                : max(0, (strtotime($retryAfter) ?: 0) - time());
            if ($seconds > 300) {
                break;
            }
            \Illuminate\Support\Sleep::for(max($seconds, 30 * (2 ** $attempt)))->seconds();
        }
        if (!$result->successful() || !is_array($result->json())) {
            throw new RuntimeException('MerchantPro API odgovor: HTTP '.$result->status());
        }
        return $result->json();
    }

    public function import(int $id, string $kind, string $platform): void
    {
        $this->save($this->get("products/$id"), $kind, $platform);
    }

    public function save(array $response, string $kind, string $platform, ?array $gallery = null): void
    {
        $p = $response['data'] ?? $response;
        if (empty($p['id']) || empty($p['name'])) {
            throw new RuntimeException('Neispravan odgovor dobavljačkog kataloga.');
        }
        $variants = $p['variants'] ?? [];
        if (($p['type'] ?? null) === 'multi_variant' && !$variants) {
            throw new RuntimeException('Dobavljač nije vratio varijante.');
        }
        if (!$variants) {
            $variants = $this->optionVariants($p);
        }
        DB::transaction(function () use ($p, $kind, $platform, $variants, $gallery) {
            $identity = ['supplier' => 'merchantpro', 'remote_id' => (string) $p['id']];
            $existing = DB::table('products')->where($identity)->lockForUpdate()->first();
            $data = [
                'category_id' => $this->categoryId($p, $existing?->category_id),
                'active' => $existing?->visibility_override ?? self::visible($p),
                'supplier_data' => json_encode($p, JSON_THROW_ON_ERROR),
                'updated_at' => now(),
            ];
            if ($gallery !== null) {
                $data['supplier_gallery'] = json_encode($gallery, JSON_THROW_ON_ERROR);
            }
            if ($existing) {
                $previous = json_decode($existing->supplier_data ?? '{}', true) ?: [];
                if ($existing->description === self::plainDescription($previous)) {
                    $data['description'] = self::plainDescription($p);
                }
                if ($existing->platform === 'PlayWorld') {
                    $data['platform'] = self::platform($p);
                    if ($existing->kind === 'account') {
                        $data['kind'] = self::kind($p);
                    }
                }
                $productId = $existing->id;
                DB::table('products')->where('id', $productId)->update($data);
            } else {
                $productId = DB::table('products')->insertGetId([...$identity, ...$data,
                    'kind' => $platform === 'PlayWorld' ? self::kind($p) : $kind, 'platform' => $platform === 'PlayWorld' ? self::platform($p) : $platform,
                    'name' => ShopCopy::clean($p['name']), 'slug' => $this->productSlug($p['name'], (int) $p['id']),
                    'description' => self::plainDescription($p), 'created_at' => now(),
                ]);
            }
            $seen = [];
            foreach ($variants as $variant) {
                if (empty($variant['id'])) {
                    throw new RuntimeException('Varijanta nema dobavljački identifikator.');
                }
                $remoteId = (string) $variant['id'];
                $seen[] = $remoteId;
                $identity = ['product_id' => $productId, 'remote_id' => $remoteId];
                $options = collect($variant['variant_options'] ?? [])->mapWithKeys(fn ($option) => [ShopCopy::clean($option['name']) => ShopCopy::clean($option['value'])])->all();
                $available = ($p['status'] ?? null) === 'active' && ($p['in_stock'] ?? false) === true
                    && ($variant['visibility'] ?? 'visible') === 'visible'
                    && ($variant['in_stock'] ?? true) === true
                    && (($variant['inventory_enabled'] ?? '') !== 'on' || (int) ($variant['stock'] ?? 0) > 0);
                $mapped = ['sku' => $variant['sku'] ?? null, 'options' => json_encode($options, JSON_THROW_ON_ERROR),
                    'available' => $available, 'updated_at' => now()];
                if (is_numeric($variant['price_gross'] ?? null)) {
                    $mapped['supplier_retail_price'] = $variant['price_gross'];
                }
                if (DB::table('variants')->where($identity)->exists()) {
                    DB::table('variants')->where($identity)->update($mapped);
                } else {
                    DB::table('variants')->insert([...$identity, ...$mapped, 'price' => 0, 'created_at' => now()]);
                }
            }
            DB::table('variants')->where('product_id', $productId)->whereNotNull('remote_id')
                ->whereNotIn('remote_id', $seen)->update(['available' => false, 'updated_at' => now()]);
        }, 3);
    }
    public function productSlug(string $name, int $remoteId, ?int $localId = null): string
    {
        $base = rtrim(mb_substr(Str::slug($name), 0, 150), '-') ?: 'proizvod';
        $slug = $base;
        $index = 0;
        while (DB::table('products')->where('slug', $slug)->when($localId, fn ($q) => $q->where('id', '!=', $localId))->exists()) {
            $index++;
            $slug = $base.'-'.$remoteId.($index > 1 ? '-'.$index : '');
        }

        return $slug;
    }

    public static function plainDescription(array $product): string
    {
        return trim(html_entity_decode(strip_tags($product['description'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    private static function platform(array $product): string
    {
        $name = ($product['name'] ?? '').' '.($product['category_name'] ?? '');
        return match (true) {
            preg_match('/\bps4\b/i', $name) && preg_match('/\bps5\b/i', $name) => 'PS4 / PS5',
            (bool) preg_match('/\bps5\b/i', $name) => 'PS5',
            (bool) preg_match('/\bps4\b/i', $name) => 'PS4',
            stripos($name, 'xbox') !== false, stripos($name, 'game pass') !== false => 'Xbox',
            (bool) preg_match('/\b(steam|pc)\b/i', $name) => 'PC',
            (bool) preg_match('/playstation|ps plus|psn/i', $name) => 'PlayStation',
            default => 'PlayWorld',
        };
    }

    private static function kind(array $product): string
    {
        $name = ($product['name'] ?? '').' '.($product['category_name'] ?? '');
        return match (true) {
            (bool) preg_match('/gift card|wallet|poklon kartic/i', $name) => 'gift',
            (bool) preg_match('/playstation plus|ps plus|game pass|ea play|pretplat/i', $name) => 'subscription',
            (bool) preg_match('/v[ -]?bucks|dopuna naloga/i', $name) => 'topup',
            default => 'account',
        };
    }

    private function optionVariants(array $product): array
    {
        $groups = $product['variant_attributes'] ?? [];
        if (!$groups) {
            return [[...$product, 'id' => 'base']];
        }

        $combinations = [['ids' => [], 'options' => [], 'delta' => 0, 'available' => true]];
        foreach ($groups as $group) {
            $options = collect($group['options'] ?? [])->sortBy('position');
            if ($options->isEmpty() || empty($group['name'])) {
                return [[...$product, 'id' => 'base', 'in_stock' => false]];
            }
            $next = [];
            foreach ($combinations as $combination) {
                foreach ($options as $option) {
                    if (empty($option['id']) || !isset($option['value'])) {
                        continue;
                    }
                    $next[] = [
                        'ids' => [...$combination['ids'], (string) $group['id'].'-'.(string) $option['id']],
                        'options' => [...$combination['options'], ['name' => $group['name'], 'value' => $option['value']]],
                        'delta' => $combination['delta'] + (float) ($option['price_gross'] ?? 0),
                        'available' => $combination['available'] && ($option['available'] ?? false) === true,
                    ];
                }
            }
            if ($next === [] || count($next) > 300) {
                return [[...$product, 'id' => 'base', 'in_stock' => false]];
            }
            $combinations = $next;
        }

        return array_map(static function ($combination) use ($product) {
            $identity = $combination['ids'];
            sort($identity, SORT_STRING);

            return [
                ...$product,
                'id' => 'opt-'.substr(hash('sha256', implode('.', $identity)), 0, 32),
                'variant_options' => $combination['options'],
                'price_gross' => is_numeric($product['price_gross'] ?? null) ? (float) $product['price_gross'] + $combination['delta'] : null,
                'in_stock' => $combination['available'],
            ];
        }, $combinations);
    }

    public static function visible(array $product): bool
    {
        return ($product['status'] ?? null) === 'active'
            && ($product['visibility'] ?? 'visible') === 'visible'
            && ($product['is_listed'] ?? true) === true;
    }

    public function categoryId(array $product, ?int $currentId = null): int
    {
        $id = filter_var($product['category_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$id && $currentId !== null) {
            return $currentId;
        }

        if (in_array($id, [48, 49, 50], true) && self::platform($product) === 'Xbox') {
            $id = 42;
            $product['category_name'] = 'Xbox';
        }
        $slug = 'playworld-'.($id ?: 0);
        $name = $product['category_name'] ?? null;
        $name = is_string($name) ? trim($name) : '';

        $categories = DB::table('categories');
        $categories->insertOrIgnore(['slug' => $slug, 'name' => $name ?: 'PlayWorld katalog']);
        if ($name !== '') {
            (clone $categories)->where('slug', $slug)->where('name', '!=', $name)->update(['name' => $name]);
        }

        return (int) $categories->where('slug', $slug)->value('id');
    }
}
