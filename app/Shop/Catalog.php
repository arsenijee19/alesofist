<?php

namespace App\Shop;

use Illuminate\Support\Facades\DB;

final class Catalog
{
    public const KINDS = [
        'account' => 'Digitalni nalog sa igrom',
        'subscription' => 'Pretplata preko naloga',
        'code' => 'Aktivacioni kod',
        'gift' => 'Poklon kartica',
        'topup' => 'Dopuna naloga',
        'physical' => 'Fizički proizvod',
        'service' => 'Servisna usluga',
    ];

    public static function products()
    {
        $markup = VariantPricing::markup(self::settings());
        $price = VariantPricing::priceSql();
        $cost = VariantPricing::costSql();
        $lowest = DB::table('variants as v')->selectRaw("MIN($price)", [$markup])
            ->whereColumn('v.product_id', 'p.id')->where('v.active', true)->where('v.available', true)
            ->where(fn ($q) => $q->whereNull('v.stock')->orWhere('v.stock', '>', 0))
            ->whereRaw("($price) > 0", [$markup])
            ->whereRaw("(v.price > 0 OR ($cost) <= ($price) OR (p.supplier IS NULL AND v.cost IS NULL))", [$markup]);

        return DB::table('products as p')
            ->join('categories as c', 'c.id', '=', 'p.category_id')
            ->where('p.active', true)->where('c.active', true)
            ->select('p.*', 'c.name as category', 'c.slug as category_slug')
            ->selectSub($lowest, 'from_price');
    }

    public static function settings(): array
    {
        return DB::table('shop_settings')->pluck('value', 'key')->all();
    }

    public static function money(int $minor): string
    {
        return number_format($minor / 100, $minor % 100 ? 2 : 0, ',', '.') . ' RSD';
    }

    public static function parseMoney(string $amount): int
    {
        if (!preg_match('/^([0-9]{1,8})(?:[.,]([0-9]{1,2}))?$/D', $amount, $matches)) {
            throw new \InvalidArgumentException('Unesite ispravan iznos u RSD.');
        }

        return (int) $matches[1] * 100 + (int) str_pad($matches[2] ?? '', 2, '0');
    }

    public static function markedPrice(int $cost, int $markupBps, int $fixed): int
    {
        return $cost + intdiv($cost * $markupBps + 5000, 10000) + $fixed;
    }
}
