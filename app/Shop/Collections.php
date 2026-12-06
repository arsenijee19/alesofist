<?php

namespace App\Shop;

final class Collections
{
    public const ITEMS = [
        'digitalne-igre' => ['Digitalne igre', ['playworld-37', 'playworld-42', 'playworld-45']],
        'ps5-igre' => ['PS5 igre', ['playworld-37', 'playworld-45']],
        'ps4-igre' => ['PS4 igre', ['playworld-37', 'playworld-45']],
        'ps-plus' => ['PlayStation Plus', ['playworld-38']],
        'xbox' => ['Xbox', ['playworld-42']],
        'gift-kartice' => ['Gift kartice', ['playworld-43', 'playworld-47']],
        'fortnite' => ['Fortnite V-Bucks', ['playworld-44']],
        'ea-play' => ['EA Play', ['playworld-41', 'playworld-48']],
        'pretprodaja' => ['Pretprodaja', ['playworld-45']],
    ];

    public const LEGACY = [
        'playworld-37' => 'digitalne-igre', 'playworld-38' => 'ps-plus', 'playstation-plus' => 'ps-plus',
        'playworld-42' => 'xbox', 'xbox-game-pass' => 'xbox', 'playworld-43' => 'gift-kartice', 'poklon-kartice' => 'gift-kartice',
        'playworld-44' => 'fortnite', 'playworld-41' => 'ea-play', 'playworld-48' => 'ea-play', 'playworld-45' => 'pretprodaja', 'playworld-49' => 'xbox', 'playworld-50' => 'xbox',
    ];

    public const NAV = ['digitalne-igre', 'ps5-igre', 'ps4-igre', 'ps-plus', 'xbox', 'gift-kartice'];
    public const SHORT = [
        'digitalne-igre' => 'igre', 'ps5-igre' => 'ps5', 'ps4-igre' => 'ps4',
        'ps-plus' => 'ps-plus', 'xbox' => 'xbox', 'gift-kartice' => 'gift-kartice',
        'fortnite' => 'fortnite', 'ea-play' => 'ea-play', 'pretprodaja' => 'pretprodaja',
    ];

    public static function url(?string $category = null, array $query = []): string
    {
        $category = self::LEGACY[$category] ?? $category;
        if (isset(self::SHORT[$category])) {
            return route('collection', ['collection' => self::SHORT[$category]] + $query);
        }

        return route('catalog', ($category ? ['category' => $category] : []) + $query);
    }
}
