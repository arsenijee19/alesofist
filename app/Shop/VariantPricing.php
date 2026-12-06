<?php

namespace App\Shop;

final class VariantPricing
{
    public const DEFAULT_MARKUP = 80000;

    public static function markup(array $settings): int
    {
        return isset($settings['supplier_markup_minor'])
            ? (int) $settings['supplier_markup_minor']
            : self::DEFAULT_MARKUP;
    }

    // SQL aliases are internal constants shared by storefront queries.
    public static function priceSql(): string
    {
        return "CASE WHEN v.price > 0 THEN v.price
            WHEN p.supplier = 'merchantpro' AND v.supplier_retail_price > 0
            THEN ROUND(v.supplier_retail_price * 100) + ?
            ELSE 0 END";
    }

    public static function costSql(): string
    {
        return "COALESCE(v.cost, CASE WHEN p.supplier = 'merchantpro' AND v.supplier_retail_price > 0
            THEN ROUND(v.supplier_retail_price * 100) END)";
    }

    public static function sellable(object $variant): bool
    {
        return $variant->available && ($variant->stock === null || $variant->stock > 0)
            && $variant->sale_price > 0
            && ($variant->price > 0 || ($variant->pricing_cost === null ? $variant->supplier === null : $variant->sale_price >= $variant->pricing_cost));
    }
}
