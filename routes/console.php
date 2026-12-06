<?php

use App\Models\User;
use App\Shop\MerchantPro;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schedule;

Artisan::command('shop:admin {email}', function () {
    $email = $this->argument('email');
    $password = $this->secret('Lozinka (najmanje 14 znakova)');
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password ?? '') < 14 || User::where('email', $email)->exists()) {
        $this->error('Proverite email, dužinu lozinke i da li korisnik već postoji.');
        return 1;
    }
    DB::table('users')->insert([
        'name' => 'GameStore administrator', 'email' => $email, 'password' => Hash::make($password),
        'role' => 'admin', 'created_at' => now(), 'updated_at' => now(),
    ]);
    $this->info('Administrator je kreiran.');
    return 0;
});

Artisan::command('shop:sync', function (MerchantPro $api, \App\Shop\MerchantProImages $images) {
    $start = 0;
    $updated = 0;
    $detailRequests = 0;
    $pending = 0;

    try {
        do {
            $page = $api->get('products', ['start' => $start, 'limit' => 100, 'include' => 'variants']);
            $rows = $page['data'] ?? null;
            if (!is_array($rows)) {
                throw new RuntimeException('Neočekivan format kataloga.');
            }

            $stored = DB::table('products')->where('supplier', 'merchantpro')
                ->whereIn('remote_id', array_column($rows, 'id'))->get()->keyBy('remote_id');

            foreach ($rows as $row) {
                if (!isset($row['id'])) {
                    continue;
                }

                $local = $stored->get($row['id']);
                $previous = json_decode($local?->supplier_data ?? '{}', true) ?: [];
                $needsDetail = !$local || empty($row['date_modified'])
                    || $row['date_modified'] !== ($previous['date_modified'] ?? null);

                if ($needsDetail && $detailRequests >= 30) {
                    $pending++;
                    continue;
                }

                $gallery = null;
                if ($needsDetail) {
                    $detailRequests++;
                    $response = $api->get('products/'.(int) $row['id']);
                    $payload = $response['data'] ?? $response;
                    if (isset($payload['images'])) {
                        try {
                            $gallery = $images->capture($payload['images']);
                        } catch (\Throwable) {
                            $this->warn('Slike nisu osvežene za proizvod #'.(int) $row['id']);
                        }
                    }
                } else {
                    $payload = array_replace($previous, $row);
                    if (!isset($payload['description'])) {
                        continue;
                    }
                    if ($payload === $previous) {
                        continue;
                    }
                }

                $api->save($payload, $local?->kind ?? 'account', $local?->platform ?? 'PlayWorld', $gallery);
                $updated++;
            }

            $start += count($rows);
            $hasMore = !empty($page['meta']['links']['next']) || ($page['meta']['has_more'] ?? false);
        } while ($hasMore && $rows !== []);
    } catch (\Illuminate\Http\Client\ConnectionException $exception) {
        $reason = str_contains($exception->getMessage(), 'resolve') ? 'DNS nije dostupan' : 'Veza sa MerchantPro nije dostupna';
        $this->error("$reason. Osveženo pre prekida: $updated.");
        return 1;
    } catch (\RuntimeException $exception) {
        $reason = preg_match('/^MerchantPro API odgovor: HTTP [1-5][0-9]{2}$/D', $exception->getMessage())
            ? $exception->getMessage() : 'Neočekivan odgovor kataloga ili lokalna greška';
        $this->error("$reason. Osveženo pre prekida: $updated.");
        return 1;
    }

    $this->info("Osveženo: $updated. Čeka detaljno osvežavanje: $pending.");
    return 0;
});

Schedule::command('shop:sync')->everyFifteenMinutes()->withoutOverlapping(30)->runInBackground();
Schedule::command('queue:work --stop-when-empty --max-time=45 --timeout=20 --tries=2')->everyFiveMinutes()->withoutOverlapping(5);

Schedule::command('queue:work shop-delivery --queue=shop-delivery --stop-when-empty --max-time=45 --timeout=30')->everyFiveMinutes()->withoutOverlapping(5);

Artisan::command('shop:import-catalog {--start=0} {--limit=50} {--without-images} {--delay=1000 : Pauza između zahteva u milisekundama}', function (MerchantPro $api, \App\Shop\MerchantProImages $images) {
    $start = max(0, (int) $this->option('start'));
    $limit = min(100, max(1, (int) $this->option('limit')));
    $delay = min(10000, max(0, (int) $this->option('delay')));
    $imported = 0;
    $imageWarnings = 0;

    try {
        do {
            $page = $api->get('products', ['start' => $start, 'limit' => $limit, 'fields' => 'id'], retryRateLimit: true);
            $entries = $page['data'] ?? null;
            if (!is_array($entries)) {
                throw new RuntimeException('Neočekivan format liste proizvoda.');
            }

            foreach ($entries as $entry) {
                $id = filter_var($entry['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                if (!$id) {
                    throw new RuntimeException('API je vratio proizvod bez ispravnog identifikatora.');
                }
                \Illuminate\Support\Sleep::for($delay)->milliseconds();
                $response = $api->get("products/$id", retryRateLimit: true);
                $product = $response['data'] ?? $response;
                $gallery = null;
                if (!$this->option('without-images')) {
                    try {
                        $gallery = $images->capture($product['images'] ?? []);
                    } catch (\Throwable) {
                        $imageWarnings++;
                        $this->warn("Slike za proizvod #$id nisu kompletno preuzete.");
                    }
                }

                $api->save($response, 'account', 'PlayWorld', $gallery);
                $imported++;
                $start++;
            }

            $hasMore = !empty($page['meta']['links']['next']) || ($page['meta']['has_more'] ?? false);
            if ($hasMore && $entries === []) {
                throw new RuntimeException('Paginacija je vratila praznu stranicu.');
            }
        } while ($hasMore);
    } catch (\Illuminate\Http\Client\ConnectionException $exception) {
        $this->error(str_contains($exception->getMessage(), 'resolve')
            ? 'MerchantPro konekcija nije dostupna: DNS ne može da razreši www.playworld.rs.'
            : 'MerchantPro konekcija nije dostupna.');
        $this->line("Uvezeno: $imported. Nastavak: --start=$start.");
        return 1;
    } catch (\RuntimeException $exception) {
        $this->error(preg_match('/^MerchantPro API odgovor: HTTP [1-5][0-9]{2}$/D', $exception->getMessage())
            ? $exception->getMessage() : 'Import je prekinut zbog neočekivanih podataka ili lokalne greške.');
        $this->line("Uvezeno: $imported. Nastavak: --start=$start.");
        return 1;
    }

    $this->info("Uvezeno ili osveženo: $imported. Proizvodi sa greškom preuzimanja slika: $imageWarnings.");
    return $imageWarnings ? 1 : 0;
});

Artisan::command('shop:align-categories', function (MerchantPro $api) {
    $matched = 0;
    $changed = 0;

    DB::table('products')->where('supplier', 'merchantpro')->whereNotNull('supplier_data')
        ->chunkById(100, function ($products) use ($api, &$matched, &$changed) {
            foreach ($products as $product) {
                $payload = json_decode($product->supplier_data, true);
                if (!is_array($payload) || (int) ($payload['category_id'] ?? 0) < 1) {
                    continue;
                }

                DB::transaction(function () use ($api, $payload, $product, &$changed) {
                    $category = $api->categoryId($payload, $product->category_id);
                    $changed += DB::table('products')->where('id', $product->id)
                        ->where('category_id', '!=', $category)->update(['category_id' => $category]);
                });
                $matched++;
            }
        });

    $this->info("Proizvodi sa PlayWorld kategorijom: $matched. Promenjena kategorija: $changed.");
});

Artisan::command('shop:apply-cached-catalog', function (MerchantPro $api) {
    $count = 0;
    DB::table('products')->where('supplier', 'merchantpro')->whereNotNull('supplier_data')
        ->chunkById(100, function ($products) use ($api, &$count) {
            foreach ($products as $product) {
                $payload = json_decode($product->supplier_data, true);
                if (!is_array($payload) || empty($payload['id'])) {
                    continue;
                }
                $api->save($payload, $product->kind, $product->platform);
                $count++;
            }
        });
    $this->info("Osveženo iz sačuvanih API podataka: $count proizvoda.");
});

Artisan::command('shop:tidy-catalog', function (MerchantPro $api) {
    $summary = ['reviewed' => 0, 'renamed' => 0, 'moved' => 0, 'deleted_demo' => 0, 'archived_demo' => 0, 'empty_description' => 0];
    DB::table('products')->where('supplier', 'merchantpro')->chunkById(100, function ($products) use ($api, &$summary) {
        foreach ($products as $product) {
            $source = json_decode($product->supplier_data ?? '{}', true) ?: [];
            $description = $product->description === MerchantPro::plainDescription($source)
                ? \App\Shop\ProductDescription::forProduct($product, $source['description'] ?? '')
                : \App\Shop\ProductDescription::render(nl2br(e($product->description ?? '')));
            $summary['reviewed']++;
            if (trim(strip_tags($description)) === '') {
                $summary['empty_description']++;
            }
            $changes = ['name' => \App\Shop\ShopCopy::clean($product->name)];
            if (str_ends_with($product->slug, '-pw-'.$product->remote_id)) {
                $changes['slug'] = $api->productSlug($product->name, (int) $product->remote_id, $product->id);
                $summary['renamed']++;
            }
            $changes['category_id'] = $api->categoryId($source, $product->category_id);
            $summary['moved'] += (int) ($changes['category_id'] !== $product->category_id);
            DB::table('products')->where('id', $product->id)->update($changes);
        }
    });

    $examples = ['demo-avanturisticka-igra', 'demo-playstation-plus-extra', 'demo-game-pass-ultimate',
        'demo-steam-poklon-kartica', 'demo-bezicni-kontroler', 'demo-trkacka-igra'];
    foreach (DB::table('products')->whereNull('supplier')->whereIn('slug', $examples)
        ->where('description', 'Demonstracioni proizvod za proveru kataloga i poručivanja.')->get() as $demo) {
        DB::transaction(function () use ($demo, &$summary) {
            $variants = DB::table('variants')->where('product_id', $demo->id);
            if (DB::table('order_items')->whereIn('variant_id', (clone $variants)->select('id'))->exists()) {
                DB::table('products')->where('id', $demo->id)->update(['active' => false]);
                $summary['archived_demo']++;
                return;
            }
            $variants->delete();
            DB::table('products')->where('id', $demo->id)->delete();
            $summary['deleted_demo']++;
        });
    }

    $this->line(json_encode($summary, JSON_THROW_ON_ERROR));
});
