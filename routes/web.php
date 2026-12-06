<?php

use App\Shop\Admin;
use App\Shop\Catalog;
use App\Shop\Store;
use Illuminate\Support\Facades\Route;

Route::get('/', [Store::class, 'home'])->name('home');
Route::get('/prodavnica/{category?}', [Store::class, 'catalog'])->name('catalog');
Route::get('/{collection}', [Store::class, 'collection'])
    ->whereIn('collection', array_values(\App\Shop\Collections::SHORT))->name('collection');
Route::get('/proizvod/{slug}', [Store::class, 'product'])->name('product');
Route::get('/korpa', [Store::class, 'cart'])->name('cart');
Route::post('/korpa', [Store::class, 'updateCart'])->block(15, 3);
Route::post('/porucivanje', [Store::class, 'checkout'])->middleware('throttle:12,1')->block(15, 3)->name('checkout');
Route::get('/porudzbina/{token}', [Store::class, 'order'])->middleware('throttle:60,1')->name('order');
Route::view('/servis-konzola', 'shop.service')->name('service');
Route::post('/servis-konzola', [Store::class, 'service'])->middleware('throttle:8,1');
Route::view('/prati-servis', 'shop.service-lookup')->name('service.lookup');
Route::post('/prati-servis', [Store::class, 'findService'])->middleware('throttle:12,1');
Route::get('/servis-konzola/pracenje/{token}', [Store::class, 'trackService'])->middleware('throttle:12,1')->name('service.track');
Route::get('/{page}', function (string $page) {
    $pages = ['uslovi' => ['Uslovi prodaje', 'terms'], 'privatnost' => ['Politika privatnosti', 'privacy'], 'kontakt' => ['Kontakt', 'contact'], 'reklamacije' => ['Reklamacije', 'claims']];
    abort_unless(isset($pages[$page]), 404);
    [$heading, $key] = $pages[$page];
    $body = Catalog::settings()[$key] ?? '';
    return view('shop.info', ['heading' => $heading, 'body' => \App\Shop\ShopCopy::clean($body ?: \App\Shop\ShopCopy::defaultPolicy($key)), 'contactPage' => $page === 'kontakt']);
})->whereIn('page', ['uslovi', 'privatnost', 'kontakt', 'reklamacije'])->name('info');
Route::get('/informacije/{page}', fn (string $page) => redirect()->route('info', $page, 301));
Route::get('/stranice/{page}', fn (string $page) => redirect()->route('info', $page, 301));
Route::get('/robots.txt', fn () => response("User-agent: *\nDisallow: /admin\nDisallow: /porudzbina/\nDisallow: /servis-konzola/pracenje/\nSitemap: ".url('/sitemap.xml')."\n")->header('Content-Type', 'text/plain'));
Route::get('/sitemap.xml', fn () => response()->view('shop.sitemap', ['products' => Catalog::products()->get(['p.slug'])], 200, ['Content-Type' => 'application/xml']));
Route::get('/admin/prijava', [Admin::class, 'loginPage'])->name('login');
Route::post('/admin/prijava', [Admin::class, 'login'])->middleware('throttle:6,1');
Route::get('/admin/{section?}', [Admin::class, 'index'])->middleware('auth')->name('admin');
Route::post('/admin/{action}', [Admin::class, 'action'])->middleware(['auth', 'throttle:60,1'])->name('admin.action');

Route::get('/media/merchantpro/{key}', function (string $key) {
    $disk = \Illuminate\Support\Facades\Storage::disk('local');
    $path = 'merchantpro/images/'.$key;
    abort_unless($disk->exists($path), 404);
    return response()->file($disk->path($path), [
        'X-Content-Type-Options' => 'nosniff',
        'Cache-Control' => 'public, max-age=86400',
    ]);
})->where('key', '[0-9a-f]{64}')->name('merchantpro.image');
