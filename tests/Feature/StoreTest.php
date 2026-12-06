<?php

namespace Tests\Feature;

use App\Models\User;
use App\Shop\Catalog;
use App\Shop\MerchantPro;
use Database\Seeders\DemoStoreSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class StoreTest extends TestCase
{
    use RefreshDatabase;

    public function test_checkout_snapshots_prices_and_digital_delivery_is_private(): void
    {
        config(['shop.operations_email' => null, 'shop.store_orders_email' => null]);
        $this->seed(DemoStoreSeeder::class);
        $product = DB::table('products')->where('kind', 'account')->first();
        $variant = DB::table('variants')->where('product_id', $product->id)->first();
        $this->get(route('product', $product->slug))->assertOk()->assertSee($product->name);
        $this->get(route('catalog', ['q' => 'Avanturistička']), ['Accept' => 'application/json'])->assertOk()->assertJsonCount(1);
        $this->post(route('cart'), ['variant' => $variant->id, 'quantity' => 2])->assertRedirect(route('cart'));
        $this->get(route('cart'))->assertOk()->assertDontSee('Ime i prezime')->assertDontSee('Adresa dostave');
        $checkout = $this->post(route('checkout'), ['email' => 'test@example.com',
            'phone' => '060123456', 'payment' => 'contact', 'terms' => 1, 'total' => 1]);
        $checkout->assertRedirect();
        $tracking = $checkout->headers->get('Location');
        $order = DB::table('orders')->first();
        $this->assertSame(2 * $variant->price, $order->total);
        $this->get($tracking)->assertOk()->assertSee($order->reference);
        $this->get(route('order', 'wrong-key'))->assertNotFound();
        $this->get(route('admin', 'porudzbine'))->assertRedirect(route('login'));
        $user = User::factory()->create();
        $this->actingAs($user)->get(route('admin'))->assertForbidden();
        DB::table('users')->where('id', $user->id)->update(['role' => 'admin']);
        $this->actingAs($user->fresh())->get(route('admin'))->assertOk();
        DB::table('shop_settings')->insert(['key' => 'paid_order_notification_email', 'value' => 'ops@example.com']);
        $this->post(route('admin.action', 'order'), ['id' => $order->id, 'status' => 'paid'])->assertRedirect();
        $this->post(route('admin.action', 'order'), ['id' => $order->id, 'status' => 'paid'])->assertConflict();
        $this->assertDatabaseCount('jobs', 1);
        \Illuminate\Support\Facades\Mail::shouldReceive('raw')->once()->withArgs(function ($body, $callback) use ($product) {
            $message = \Mockery::mock();
            $message->shouldReceive('to')->once()->with('ops@example.com')->andReturnSelf();
            $message->shouldReceive('subject')->once()->andReturnSelf();
            $callback($message);

            return str_contains($body, $product->name) && !str_contains($body, 'test@example.com');
        });
        $this->artisan('queue:work shop-delivery --queue=shop-delivery --once')->assertSuccessful();

        $this->post(route('admin.action', 'order'), ['id' => $order->id, 'status' => 'delivered', 'delivery' => 'DEMO-CODE'])->assertRedirect();
        $this->assertStringNotContainsString('DEMO-CODE', DB::table('deliveries')->value('payload'));
        $this->get($tracking)->assertOk()->assertDontSee('DEMO-CODE');
        $this->assertDatabaseHas('deliveries', ['order_id' => $order->id, 'email_status' => 'queued']);
        $this->assertDatabaseHas('jobs', ['queue' => 'shop-delivery']);
        $this->get(route('admin', ['section' => 'porudzbine', 'id' => $order->id]))->assertOk()->assertSee('Digitalna isporuka čeka slanje');
        \Illuminate\Support\Facades\Mail::shouldReceive('raw')->once()->withArgs(function ($body, $callback) {
            $message = \Mockery::mock();
            $message->shouldReceive('to')->once()->with('test@example.com')->andReturnSelf();
            $message->shouldReceive('subject')->once()->andReturnSelf();
            $callback($message);
            return str_contains($body, 'DEMO-CODE');
        });
        $this->artisan('queue:work shop-delivery --queue=shop-delivery --once')->assertSuccessful();
        $this->assertDatabaseHas('deliveries', ['order_id' => $order->id, 'email_status' => 'sent']);
        $this->get($tracking)->assertOk()->assertSee('DEMO-CODE');
    }

    public function test_bank_transfer_page_separates_legal_seller_from_account_holder(): void
    {
        $this->seed(DemoStoreSeeder::class);
        foreach ([
            'business_name' => 'Demo prodavnica PR',
            'bank_recipient' => 'Demo primalac',
            'bank_name' => 'Demo banka',
            'bank_account' => '000000000000000000',
        ] as $key => $value) {
            DB::table('shop_settings')->updateOrInsert(['key' => $key], ['value' => $value]);
        }

        $variant = DB::table('variants')->first();
        $this->post(route('cart'), ['variant' => $variant->id, 'quantity' => 1])->assertRedirect(route('cart'));
        $checkout = $this->post(route('checkout'), [
            'email' => 'bank-test@example.com', 'phone' => '060123456', 'payment' => 'bank', 'terms' => 1,
        ])->assertRedirect();

        $this->get($checkout->headers->get('Location'))
            ->assertOk()
            ->assertSee('Demo primalac')
            ->assertSee('Demo banka')
            ->assertSee('000000000000000000')
            ->assertDontSee('Demo prodavnica PR</dd>');
    }

    public function test_merchantpro_import_preserves_local_data_and_excludes_removed_variants(): void
    {
        config(['services.merchantpro.key' => 'fixture', 'services.merchantpro.secret' => 'fixture']);
        $fixture = ['id' => 578, 'name' => 'Test igra', 'category_id' => 37, 'category_name' => 'Digitalne Igre', 'type' => 'multi_variant', 'status' => 'active', 'in_stock' => true, 'variants' => [
            ['id' => 111, 'sku' => 'STD', 'price_gross' => 4999, 'variant_options' => [['name' => 'Izdanje', 'value' => 'Standard']]],
            ['id' => 222, 'sku' => 'DEL', 'price_gross' => 6999, 'variant_options' => [['name' => 'Izdanje', 'value' => 'Deluxe']]],
        ]];
        $next = $fixture;
        array_pop($next['variants']);
        $next['category_id'] = 38;
        $next['category_name'] = 'PlayStation Plus';
        Http::fake(['https://www.playworld.rs/api/v2/products/578' => Http::sequence()->push($fixture)->push($next)]);
        $adapter = app(MerchantPro::class);
        $adapter->import(578, 'account', 'PS5');
        DB::table('products')->update(['name' => 'Lokalni naziv']);
        DB::table('variants')->where('remote_id', '111')->update(['price' => 640000, 'cost' => 500000]);
        $adapter->import(578, 'account', 'PS5');
        $this->assertDatabaseCount('products', 1);
        $this->assertDatabaseHas('products', ['name' => 'Lokalni naziv', 'category_id' => DB::table('categories')->where('slug', 'playworld-38')->value('id')]);
        $this->assertDatabaseHas('variants', ['remote_id' => '111', 'price' => 640000, 'cost' => 500000]);
        $this->assertDatabaseHas('variants', ['remote_id' => '222', 'available' => false]);
        $this->assertSame(600000, Catalog::markedPrice(500000, 1500, 25000));
    }

    public function test_bulk_catalog_paginates_and_caches_images_without_using_retail_as_cost(): void
    {
        config(['services.merchantpro.key' => 'fixture', 'services.merchantpro.secret' => 'fixture']);
        \Illuminate\Support\Sleep::fake();
        $storage = \Illuminate\Support\Facades\Storage::fake('local');
        $image = 'https://f.cdnmp.net/test/sample.png';
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aX9sAAAAASUVORK5CYII=');
        Http::fake([
            'https://www.playworld.rs/api/v2/products?*' => Http::sequence()
                ->push([], 429, ['Retry-After' => '45'])
                ->push(['data' => [['id' => 578]], 'meta' => ['links' => ['next' => '/api/v2/products?start=1']]])
                ->push(['data' => [['id' => 456]], 'meta' => ['links' => ['next' => null]]]),
            'https://www.playworld.rs/api/v2/products/578' => Http::response([
                'id' => 578, 'name' => 'Test igra', 'description' => '<p>Igra &amp; vodič</p>', 'category_id' => 10,
                'category_name' => 'Igre', 'status' => 'active', 'in_stock' => true, 'price_gross' => 4999,
                'images' => [['url' => $image, 'caption' => 'Omot']],
            ]),
            'https://www.playworld.rs/api/v2/products/456' => Http::response([
                'id' => 456, 'name' => 'Test pretplata', 'category_id' => 20, 'price_gross' => 2999,
            ]),
            $image => Http::response($png, 200, ['Content-Type' => 'image/png']),
        ]);

        $this->artisan('shop:import-catalog --limit=1')->assertSuccessful();
        $this->assertDatabaseCount('products', 2);
        $this->assertDatabaseHas('products', ['remote_id' => '578', 'description' => 'Igra & vodič', 'active' => true]);
        $this->assertDatabaseHas('variants', ['supplier_retail_price' => 4999, 'price' => 0, 'cost' => null]);
        $key = hash('sha256', $image);
        $storage->assertExists('merchantpro/images/'.$key);
        $this->get(route('merchantpro.image', $key))->assertOk();
        Http::assertSent(fn ($request) => $request->url() === $image && !$request->hasHeader('Authorization'));
    }

    public function test_internal_notices_route_store_orders_and_service_requests(): void
    {
        $this->seed(DemoStoreSeeder::class);
        $variant = DB::table('variants')->first();
        $this->post(route('cart'), ['variant' => $variant->id, 'quantity' => 1])->assertRedirect();
        $this->post(route('checkout'), ['email' => 'buyer@example.com', 'phone' => '060123456', 'payment' => 'contact', 'terms' => 1])->assertRedirect();
        $this->post(route('service'), ['name' => 'Test', 'email' => 'buyer@example.com', 'phone' => '060123456',
            'device' => 'PS5', 'description' => 'Ne uključuje se'])->assertRedirect();
        $this->assertDatabaseCount('jobs', 2);

        foreach ([
            ['addresses' => ['orders@example.test', 'sales@example.test'], 'subject' => 'Nova GameStore porudžbina'],
            ['addresses' => ['orders@example.test'], 'subject' => 'Novi GameStore servisni zahtev'],
        ] as $expected) {
            \Illuminate\Support\Facades\Mail::shouldReceive('raw')->once()->ordered()->withArgs(function ($body, $callback) use ($expected) {
                $message = \Mockery::mock();
                $message->shouldReceive('to')->once()->with($expected['addresses'])->andReturnSelf();
                $message->shouldReceive('subject')->once()->with(\Mockery::on(fn ($subject) => str_starts_with($subject, $expected['subject'])))->andReturnSelf();
                $callback($message);
                return !str_contains($body, 'buyer@example.com');
            });
        }

        $this->artisan('queue:work shop-delivery --queue=shop-delivery --once')->assertSuccessful();
        $this->artisan('queue:work shop-delivery --queue=shop-delivery --once')->assertSuccessful();
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_admin_sections_render_and_imported_visibility_can_be_overridden(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin);
        foreach (['pregled', 'proizvodi', 'kategorije', 'porudzbine', 'servis', 'uvoz', 'podesavanja'] as $section) {
            $this->get(route('admin', $section))->assertOk();
        }

        $payload = ['id' => 123, 'name' => 'Test katalog', 'status' => 'active', 'is_listed' => true,
            'category_id' => 37, 'category_name' => 'Digitalne Igre', 'in_stock' => true, 'price_gross' => 4999];
        $adapter = app(MerchantPro::class);
        $adapter->save($payload, 'account', 'PS5');
        $product = DB::table('products')->where('remote_id', '123')->first();

        $this->get(route('admin', ['section' => 'proizvodi', 'id' => $product->id, 'q' => 'Test']))
            ->assertOk()->assertSee('Prati PlayWorld')->assertSee('U prodaji');

        $this->post(route('admin.action', 'product'), [
            'id' => $product->id, 'name' => $product->name, 'slug' => $product->slug,
            'category_id' => $product->category_id, 'platform' => 'PS5', 'kind' => 'account', 'visibility_mode' => 'hide',
        ])->assertRedirect();
        $adapter->save($payload, 'account', 'PS5');
        $this->assertDatabaseHas('products', ['id' => $product->id, 'active' => false, 'visibility_override' => false]);
    }

    public function test_merchantpro_basic_options_keep_prices_and_replace_supplier_contact(): void
    {
        $product = ['id' => 578, 'name' => 'GTA VI PS5', 'type' => 'basic', 'status' => 'active',
            'in_stock' => true, 'price_gross' => 4999, 'category_id' => 37, 'category_name' => 'Digitalne Igre',
            'description' => '<h2>O igri</h2><p>Test opis</p><p>Pozovite +381 60 612 1906</p>'
                .'<a href="tel:+381606121906">Drugi kontakt</a><p>Kontaktirajte podršku</p><script>NE_PUBLIKUJ</script>',
            'variant_attributes' => [['id' => 9, 'name' => 'Način igranja', 'options' => [
                ['id' => 106, 'value' => 'Igranje sa Vašeg naloga', 'available' => true, 'price_gross' => 2000],
                ['id' => 123, 'value' => 'Igranje sa dobijenog naloga', 'available' => true],
            ]]],
        ];
        app(MerchantPro::class)->save($product, 'account', 'PlayWorld');
        $this->assertDatabaseCount('variants', 2);
        $this->assertDatabaseHas('variants', ['supplier_retail_price' => 6999, 'price' => 0, 'cost' => null]);
        $this->assertDatabaseHas('variants', ['supplier_retail_price' => 4999]);
        $variant = DB::table('variants')->first();
        $this->post(route('cart'), ['variant' => $variant->id, 'quantity' => 1])->assertRedirect(route('cart'));
        $this->get(route('cart'))->assertOk()->assertSee('7.799 RSD');
        DB::table('shop_settings')->insert(['key' => 'supplier_markup_minor', 'value' => '100000']);
        $this->get(route('cart'))->assertOk()->assertSee('7.999 RSD');
        $this->post(route('checkout'), ['email' => 'buyer@example.com', 'phone' => '060123456',
            'payment' => 'contact', 'terms' => 1])->assertRedirect();
        $this->assertDatabaseHas('order_items', ['variant_id' => $variant->id, 'price' => 799900]);
        DB::table('shop_settings')->where('key', 'supplier_markup_minor')->update(['value' => '80000']);
        $this->assertDatabaseHas('order_items', ['variant_id' => $variant->id, 'price' => 799900]);
        $this->get(route('product', 'gta-vi-ps5'))->assertOk()
            ->assertSee('<h3>O igri</h3>', false)->assertSee('Igranje sa dobijenog naloga')->assertSee('5.799 RSD')->assertDontSee('Referentna cena')
            ->assertSee('tel:+381644671806')->assertSee('sms:+381644671806')
            ->assertSee('viber://chat?number=%2B381644671806')->assertSee('https://wa.me/381644671806')
            ->assertDontSee('+381 60 612 1906')->assertDontSee('Drugi kontakt')->assertDontSee('Kontaktirajte podršku')->assertDontSee('NE_PUBLIKUJ');
    }

    public function test_scheduled_sync_refreshes_existing_variant_retail_price_from_catalog_page(): void
    {
        config(['services.merchantpro.key' => 'fixture', 'services.merchantpro.secret' => 'fixture']);
        $product = ['id' => 458, 'name' => 'Xbox Game Pass', 'description' => '<p>Detalji</p>',
            'type' => 'multi_variant', 'status' => 'active', 'in_stock' => true,
            'date_modified' => '2026-12-04T15:00:00+00:00',
            'variants' => [['id' => 11, 'price_gross' => 2999, 'in_stock' => true]]];
        app(MerchantPro::class)->save($product, 'account', 'PlayWorld');
        $pageRow = $product;
        unset($pageRow['description']);
        $pageRow['variants'][0]['price_gross'] = 3499;
        Http::preventStrayRequests();
        Http::fake(['https://www.playworld.rs/api/v2/products?*' => Http::response([
            'data' => [$pageRow], 'meta' => ['links' => ['next' => null]],
        ])]);

        $this->artisan('shop:sync')->assertSuccessful();
        $this->assertDatabaseHas('variants', ['remote_id' => '11', 'supplier_retail_price' => 3499]);
        $this->assertDatabaseHas('products', ['remote_id' => '458', 'description' => 'Detalji']);
        Http::assertSentCount(1);
    }

    public function test_catalog_collections_and_legacy_product_links(): void
    {
        $this->seed(DemoStoreSeeder::class);
        $adapter = app(MerchantPro::class);
        $adapter->save(['id' => 56, 'name' => 'Igra za PS5', 'status' => 'active',
            'category_id' => 37, 'category_name' => 'Digitalne Igre', 'price_gross' => 2999, 'in_stock' => true], 'account', 'PlayWorld');
        $adapter->save(['id' => 456, 'name' => 'PlayStation Plus Extra', 'status' => 'active',
            'category_id' => 38, 'category_name' => 'PlayStation Plus'], 'account', 'PlayWorld');

        $this->get('/prodavnica/ps5-igre')->assertRedirect('/ps5');
        $this->get('/ps5')->assertOk()->assertSee('Igra za PS5')->assertDontSee('Avanturistička igra');
        $this->get('/ps5?min=3500&max=4000&available=1')->assertOk()->assertSee('Igra za PS5')
            ->assertSee('Od 3.500 RSD')->assertSee('Do 4.000 RSD');
        $this->get('/ps5?max=2500')->assertOk()->assertDontSee('Igra za PS5');
        $this->get('/ps-plus')->assertOk()->assertSee('PlayStation Plus Extra')->assertDontSee('Demo');
        $this->get('/proizvod/igra-za-ps5-pw-56')->assertRedirect('/proizvod/igra-za-ps5');
        $this->get('/uslovi')->assertOk()->assertSee('Plaćanje i isporuka');
    }

    public function test_order_notes_are_private_and_contact_details_can_be_corrected(): void
    {
        $this->seed(DemoStoreSeeder::class);
        $variant = DB::table('variants')->first();
        $this->post(route('cart'), ['variant' => $variant->id, 'quantity' => 1]);
        $checkout = $this->post(route('checkout'), ['email' => 'buyer@example.com', 'phone' => '060123456',
            'payment' => 'contact', 'terms' => 1, 'note' => 'Pozovite posle 17h']);
        $tracking = $checkout->headers->get('Location');
        $order = DB::table('orders')->first();
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->post(route('admin.action', 'order-note'), ['id' => $order->id, 'internal_note' => 'Interna provera'])->assertRedirect();
        $this->post(route('admin.action', 'order-details'), [
            'id' => $order->id, 'email' => 'updated@example.com', 'phone' => '060123456',
            'note' => 'Pozovite posle 17h',
        ])->assertRedirect();
        $this->assertDatabaseHas('orders', ['id' => $order->id, 'email' => 'updated@example.com', 'note' => 'Pozovite posle 17h']);
        $this->get(route('admin', ['section' => 'porudzbine', 'id' => $order->id]))->assertOk()->assertSee('Interna provera');
        $this->get($tracking)->assertOk()->assertDontSee('Interna provera');
    }

    public function test_empty_cart_and_service_form_have_their_primary_actions(): void
    {
        $this->get(route('cart'))->assertOk()->assertSee('Vaša korpa je prazna')
            ->assertSee('Pogledajte ponudu')->assertSee('lucide/shopping-bag');
        $this->get(route('service'))->assertOk()->assertSee('Uređaj i kvar')->assertSee('Kontakt podaci')
            ->assertSee('Pošaljite servisni zahtev')->assertSee('tel:+381644671806');
    }

    public function test_admin_sends_service_shipping_instructions_immediately(): void
    {
        $this->post(route('service'), ['name' => 'Test', 'email' => 'buyer@example.com', 'phone' => '060123456',
            'device' => 'PS5', 'description' => 'Ne uključuje se'])->assertRedirect();
        $service = DB::table('service_requests')->first();
        $admin = User::factory()->create(['role' => 'admin']);
        config(['mail.default' => 'smtp']);

        \Illuminate\Support\Facades\Mail::shouldReceive('raw')->once()->withArgs(function ($body, $callback) {
            $message = \Mockery::mock();
            $message->shouldReceive('to')->once()->with('buyer@example.com')->andReturnSelf();
            $message->shouldReceive('subject')->once()->with(\Mockery::on(fn ($subject) => str_starts_with($subject, '[TEST]')))->andReturnSelf();
            $callback($message);

            return str_contains($body, 'Subotica') && str_contains($body, 'Poštarinu (PTT) platite')
                && str_contains($body, 'nemojte slati uređaj');
        })->andReturn(\Mockery::mock(\Illuminate\Mail\SentMessage::class));

        $this->actingAs($admin)->post(route('admin.action', 'service-send-address'), ['id' => $service->id])
            ->assertRedirect()->assertSessionHas('success', 'Probni email sa instrukcijama je poslat.');
        $this->assertDatabaseHas('shop_audit', ['reference' => $service->reference, 'action' => 'service-send-address']);
        $this->get(route('admin', ['section' => 'servis', 'id' => $service->id]))->assertOk()->assertSee('Poslednje slanje');
    }

    public function test_service_receipt_issues_a_code_and_public_updates_are_emailed(): void
    {
        config(['shop.operations_email' => null]);
        $this->post(route('service'), ['name' => 'Servis Test', 'email' => 'buyer@example.com',
            'phone' => '060123456', 'device' => 'PS5', 'description' => 'Ne uključuje se'])->assertRedirect();
        $service = DB::table('service_requests')->first();
        $admin = User::factory()->create(['role' => 'admin']);
        $handler = route('admin.action', 'service');
        $this->actingAs($admin)->post($handler, ['id' => $service->id, 'status' => 'repair'])
            ->assertSessionHasErrors('status');
        $this->post(route('service.lookup'), ['code' => $service->reference])->assertSessionHasErrors('code');
        $this->post($handler, ['id' => $service->id, 'status' => 'received'])->assertRedirect();
        $this->post($handler, ['id' => $service->id, 'status' => 'received'])->assertRedirect();
        $this->post($handler, ['id' => $service->id, 'status' => 'parts', 'message' => 'Procena: 7 dana'])->assertRedirect();
        $this->assertDatabaseCount('service_updates', 2);
        $this->assertDatabaseCount('jobs', 2);

        $code = null;
        foreach (['Uređaj primljen', 'Novosti o servisu'] as $index => $label) {
            \Illuminate\Support\Facades\Mail::shouldReceive('raw')->once()->ordered()
                ->withArgs(function ($body, $callback) use ($index, $label, &$code) {
                    $message = \Mockery::mock();
                    $message->shouldReceive('to')->once()->with('buyer@example.com')->andReturnSelf();
                    $message->shouldReceive('subject')->once()->with(\Mockery::on(fn ($subject) => str_contains($subject, $label)))->andReturnSelf();
                    $callback($message);
                    if ($index === 0 && preg_match('/Broj za praćenje: (\d{4} \d{4} \d{4} \d{4})/', $body, $match)) {
                        $code = $match[1];
                    }

                    return $index === 0 ? $code !== null : str_contains($body, 'Procena: 7 dana');
                })->andReturn(\Mockery::mock(\Illuminate\Mail\SentMessage::class));
        }
        $this->artisan('queue:work shop-delivery --queue=shop-delivery --once')->assertSuccessful();
        $this->artisan('queue:work shop-delivery --queue=shop-delivery --once')->assertSuccessful();
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseHas('service_requests', ['id' => $service->id,
            'tracking_hash' => hash('sha256', str_replace(' ', '', $code))]);

        auth()->logout();
        $this->get(route('service.lookup'))->assertOk()->assertSee('Broj za praćenje');
        $this->post(route('service.lookup'), ['code' => '1111'])->assertSessionHasErrors('code');
        $tracking = $this->post(route('service.lookup'), ['code' => $code]);
        $tracking->assertRedirect();
        $this->get($tracking->headers->get('Location'))->assertOk()->assertSee('Čeka rezervni deo')
            ->assertSee('Procena: 7 dana')->assertDontSee('buyer@example.com');
        $this->post(route('service.lookup'), ['code' => strtolower($service->reference)])
            ->assertRedirect(route('service.track', $service->reference));
        $this->get(route('service.track', $service->reference))->assertOk()->assertSee('Procena: 7 dana')
            ->assertDontSee('buyer@example.com');
    }

    public function test_admin_operational_lists_paginate_and_find_specific_records(): void
    {
        foreach (range(1, 500) as $n) {
            DB::table('orders')->insert([
                'reference' => sprintf('GS-%012d', $n), 'access_hash' => hash('sha256', 'order-'.$n),
                'name' => 'Kupac '.$n, 'email' => "buyer{$n}@example.com", 'phone' => '060123456',
                'payment' => 'contact', 'status' => $n % 2 ? 'awaiting' : 'paid', 'total' => 100000,
                'created_at' => '2026-01-02 11:00:00', 'updated_at' => '2026-01-02 11:00:00',
            ]);
        }
        foreach (range(1, 100) as $n) {
            DB::table('service_requests')->insert([
                'reference' => sprintf('SR-%010d', $n), 'access_hash' => hash('sha256', 'service-'.$n),
                'name' => 'Kupac '.$n, 'email' => "service{$n}@example.com", 'phone' => '060123456',
                'device' => 'Konzola '.$n, 'description' => 'Detalji kvara', 'status' => 'diagnosis',
                'created_at' => '2026-01-01 23:10:00', 'updated_at' => '2026-01-02 11:00:00',
            ]);
        }
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->get('/admin/porudzbine?status=paid&per_page=50')->assertOk()->assertSee('250 rezultata')
            ->assertSee('GS-000000000500')->assertDontSee('GS-000000000499');
        $this->get('/admin/porudzbine?per_page=50&page=2&sort=oldest')->assertOk()->assertSee('GS-000000000051')
            ->assertDontSee('GS-000000000050');
        $this->get('/admin/servis?q=%2342')->assertOk()->assertSee('SR-0000000042')->assertDontSee('SR-0000000043');
        $this->get('/admin/servis?q=sr0000000100')->assertOk()->assertSee('SR-0000000100')->assertSee('1 rezultata');
        $this->get('/admin/servis?from=2026-01-02&to=2026-01-02')->assertOk()->assertSee('100 rezultata');
        $this->get('/admin/servis?from=2026-01-01&to=2026-01-01')->assertOk()->assertSee('Nema rezultata');
    }

    public function test_admin_quick_edit_updates_sales_price_and_product_name(): void
    {
        app(MerchantPro::class)->save([
            'id' => 578, 'name' => 'GTA VI PS5', 'status' => 'active', 'price_gross' => 4999,
            'in_stock' => true, 'category_id' => 37, 'category_name' => 'Digitalne Igre',
        ], 'account', 'PlayWorld');
        $product = DB::table('products')->first();
        $variant = DB::table('variants')->first();
        $this->postJson(route('admin.action', 'quick-price'), ['id' => $variant->id, 'value' => '3500'])->assertUnauthorized();
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->postJson(route('admin.action', 'quick-product'), ['id' => $product->id, 'field' => 'name', 'value' => 'GTA VI PS5 Standard'])->assertOk();
        $this->postJson(route('admin.action', 'quick-price'), ['id' => $variant->id, 'value' => '3500'])
            ->assertOk()->assertJsonPath('price', 350000);
        $this->get('/proizvod/gta-vi-ps5')->assertOk()->assertSee('GTA VI PS5 Standard')->assertSee('3.500 RSD');
        $this->get('/ps5?q=gta%206')->assertOk()->assertSee('3.500 RSD');
        $this->postJson(route('admin.action', 'quick-price'), ['id' => $variant->id, 'value' => ''])->assertOk();
        $this->get('/proizvod/gta-vi-ps5')->assertOk()->assertSee('5.799 RSD');
    }

    public function test_service_request_has_a_private_tracking_link(): void
    {
        $response = $this->post(route('service'), ['name' => 'Test', 'email' => 'test@example.com', 'phone' => '060123456', 'device' => 'PS5', 'description' => 'Kontroler se ne povezuje.']);
        $response->assertRedirect();
        $this->get($response->headers->get('Location'))->assertOk()->assertSee('Primljeno')->assertDontSee('test@example.com');
    }
}
