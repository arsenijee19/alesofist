<?php

namespace App\Shop;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class Store
{
    public function home()
    {
        $featured = config('shop.featured_products');
        $catalog = Catalog::products()->where('p.supplier', 'merchantpro')
            ->whereIn('p.remote_id', $featured)->get()->keyBy('remote_id');
        $products = collect($featured)->map(fn ($id) => $catalog->get($id))->filter()->values();

        return view('shop.home', ['products' => $products]);
    }

    public function collection(Request $request, string $collection)
    {
        return $this->catalog($request, array_search($collection, Collections::SHORT, true) ?: null);
    }

    public function catalog(Request $request, ?string $category = null)
    {
        $data = $request->validate([
            'q' => 'nullable|string|max:120', 'platform' => 'nullable|in:PS5,PS4,Xbox,PC',
            'sort' => 'nullable|in:new,asc,desc,name', 'min' => 'nullable|integer|min:0|max:999999',
            'max' => 'nullable|integer|min:0|max:999999', 'available' => 'nullable|in:1',
        ]);
        if (isset($data['min'], $data['max']) && (int) $data['max'] < (int) $data['min']) {
            throw ValidationException::withMessages(['max' => 'Najviša cena mora biti veća ili jednaka najnižoj.']);
        }

        $category = Collections::LEGACY[$category] ?? $category;
        if ($request->routeIs('catalog') && isset(Collections::SHORT[$category]) && !$request->expectsJson()) {
            return redirect(Collections::url($category, $request->query()), 301);
        }

        $query = Catalog::products();
        $fixedPlatform = null;
        if ($collection = Collections::ITEMS[$category] ?? null) {
            [$name, $slugs] = $collection;
            $categoryRow = (object) ['name' => $name];
            $query->whereIn('c.slug', $slugs)->where('p.supplier', 'merchantpro');
            if (in_array($category, ['ps4-igre', 'ps5-igre'], true)) {
                $fixedPlatform = $category === 'ps4-igre' ? 'PS4' : 'PS5';
                $query->whereIn('p.platform', [$fixedPlatform, 'PS4 / PS5'])->whereIn('p.kind', ['account', 'code']);
            }
        } else {
            $categoryRow = $category ? DB::table('categories')->where(['slug' => $category, 'active' => true])->first() : null;
            abort_if($category && !$categoryRow, 404);
            $query->when($categoryRow, fn ($q) => $q->where('p.category_id', $categoryRow->id));
        }

        if ($term = trim($data['q'] ?? '')) {
            $normalized = preg_replace([
                '/\bgta\s*6\b/i', '/\bgta\s*5\b/i', '/\bfc\s*27\b/i',
                '/\bnba\s*27\b/i', '/\bspider\s*man\b/i', '/\brdr\s*2\b/i', '/\bps\s*plus\b/i',
            ], ['GTA VI', 'GTA V', 'FC 27', 'NBA 2K27', 'Spider-Man', 'Red Dead Redemption 2', 'PlayStation Plus'], $term);
            foreach (preg_split('/\s+/u', $normalized) as $word) {
                $values = match (mb_strtolower($word)) {
                    'gta' => ['gta', 'grand theft auto'],
                    'vi' => ['vi', 'gta 6'],
                    'v' => [' v ', 'gta 5'],
                    default => [$word],
                };
                $query->where(function ($match) use ($values) {
                    foreach ($values as $value) {
                        $pattern = '%'.strtr($value, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
                        $match->orWhereRaw("p.name LIKE ? ESCAPE '!'", [$pattern])
                            ->orWhereRaw("p.platform LIKE ? ESCAPE '!'", [$pattern]);
                    }
                });
            }
        }

        $platformCounts = [];
        if (!$fixedPlatform && !$request->expectsJson()) {
            $platformCounts = (clone $query)->reorder()->select('p.platform')
                ->selectRaw('count(*) as total')->groupBy('p.platform')->pluck('total', 'platform')->all();
        }

        if (!$fixedPlatform && ($platform = $data['platform'] ?? null)) {
            $allowed = in_array($platform, ['PS4', 'PS5'], true) ? [$platform, 'PS4 / PS5'] : [$platform];
            $query->whereIn('p.platform', $allowed);
        }
        $listing = DB::query()->fromSub($query, 'listing');
        $listing->when(isset($data['min']), fn ($q) => $q->where('from_price', '>=', (int) $data['min'] * 100))
            ->when(isset($data['max']), fn ($q) => $q->where('from_price', '<=', (int) $data['max'] * 100))
            ->when(!empty($data['available']), fn ($q) => $q->whereNotNull('from_price'));
        if ($request->expectsJson() && !empty($normalized)) {
            $listing->orderByRaw('CASE WHEN LOWER(name) = ? THEN 0 WHEN LOWER(name) LIKE ? THEN 1 ELSE 2 END',
                [mb_strtolower($normalized), mb_strtolower($normalized).'%']);
            $featured = config('shop.featured_products');
            $order = implode(' ', array_map(fn ($index) => 'WHEN ? THEN '.$index, array_keys($featured)));
            $listing->orderByRaw('CASE remote_id '.$order.' ELSE '.count($featured).' END', $featured);
        }
        match ($data['sort'] ?? 'name') {
            'asc' => $listing->orderByRaw('CASE WHEN from_price IS NULL THEN 1 ELSE 0 END')->orderBy('from_price'),
            'desc' => $listing->orderByDesc('from_price'),
            'new' => $listing->latest('id'),
            default => $listing->orderByRaw('LOWER(name) ASC'),
        };
        $products = $listing->orderByDesc('id')->paginate(16)->withQueryString();
        if ($request->expectsJson()) {
            return response()->json($products->getCollection()->take(6)->map(fn ($p) => [
                'name' => $p->name, 'url' => route('product', $p->slug), 'platform' => $p->platform,
                'price' => $p->from_price !== null ? Catalog::money($p->from_price) : 'Nedostupno',
            ])->values());
        }
        return view('shop.catalog', compact('products', 'categoryRow', 'category', 'platformCounts', 'fixedPlatform', 'data'));
    }

    public function product(string $slug)
    {
        $product = Catalog::products()->where('p.slug', $slug)->first();
        if (!$product && preg_match('/^(.+)-pw-([0-9]+)$/D', $slug, $old)) {
            $product = Catalog::products()->where('p.supplier', 'merchantpro')->where('p.remote_id', $old[2])->first();
            if ($product) {
                return redirect()->route('product', $product->slug, 301);
            }
        }
        abort_unless($product, 404);
        $variants = DB::table('variants as v')->join('products as p', 'p.id', '=', 'v.product_id')
            ->where(['v.product_id' => $product->id, 'v.active' => true])->orderBy('v.id')
            ->select('v.*', 'p.supplier')
            ->selectRaw(VariantPricing::priceSql().' AS sale_price', [VariantPricing::markup(Catalog::settings())])
            ->selectRaw(VariantPricing::costSql().' AS pricing_cost')
            ->get()->filter(function ($variant) use ($product) {
                return $product->supplier !== 'merchantpro' || $variant->remote_id !== 'base' || $variant->available;
            })->map(fn ($variant) => [
                'id' => $variant->id, 'options' => (object) collect(json_decode($variant->options, true))->mapWithKeys(fn ($value, $key) => [ShopCopy::clean((string) $key) => ShopCopy::clean((string) $value)])->all(),
                'price' => $variant->sale_price > 0 ? Catalog::money($variant->sale_price) : 'Cena na upit',
                'selectable' => $variant->available && ($variant->stock === null || $variant->stock > 0),
                'available' => VariantPricing::sellable($variant),
            ])->values();
        $source = json_decode($product->supplier_data ?? '{}', true) ?: [];
        $original = $source['description'] ?? '';
        $normalized = MerchantPro::plainDescription($source);
        $description = $product->supplier && $product->description === $normalized
            ? ProductDescription::forProduct($product, $original)
            : ProductDescription::render(nl2br(e($product->description ?? '')));
        return view('shop.product', compact('product', 'variants', 'description'));
    }

    private function lines(Request $request, bool $lock = false)
    {
        $cart = $request->session()->get('cart', []);
        $query = DB::table('variants as v')->join('products as p', 'p.id', '=', 'v.product_id')
            ->join('categories as c', 'c.id', '=', 'p.category_id')
            ->whereIn('v.id', array_keys($cart))
            ->select('v.*', 'v.active as variant_active', 'p.active as product_active', 'c.active as category_active', 'p.name', 'p.kind', 'p.slug', 'p.supplier')
            ->selectRaw(VariantPricing::priceSql().' AS sale_price', [VariantPricing::markup(Catalog::settings())])
            ->selectRaw(VariantPricing::costSql().' AS pricing_cost');
        return $query->when($lock, fn ($q) => $q->lockForUpdate())->orderBy('v.id')->get()->map(function ($row) use ($cart) {
            $row->quantity = $cart[$row->id];
            $row->can_buy = $row->variant_active && $row->product_active && $row->category_active
                && VariantPricing::sellable($row) && ($row->stock === null || $row->stock >= $row->quantity);
            $row->price = (int) $row->sale_price;
            return $row;
        });
    }

    public function cart(Request $request)
    {
        return view('shop.cart', ['lines' => $this->lines($request), 'settings' => Catalog::settings()]);
    }

    public function updateCart(Request $request)
    {
        $data = $request->validate(['variant' => 'required|integer|exists:variants,id', 'quantity' => 'required|integer|min:0|max:20']);
        $cart = $request->session()->get('cart', []);
        $previous = $cart;
        if ((int) $data['quantity'] === 0) {
            unset($cart[$data['variant']]);
        } else {
            $cart[$data['variant']] = (int) $data['quantity'];
        }
        $request->session()->put('cart', $cart);
        $line = $this->lines($request)->firstWhere('id', (int) $data['variant']);
        if ($line && !$line->can_buy) {
            $request->session()->put('cart', $previous);
            return back()->withErrors(['cart' => 'Izabrana količina trenutno nije dostupna.']);
        }
        return redirect()->route('cart');
    }

    public function checkout(Request $request)
    {
        $settings = Catalog::settings();
        $data = $request->validate([
            'name' => 'nullable|string|max:120', 'email' => 'required|email|max:190',
            'phone' => ['required', 'string', 'max:30', 'regex:/^\+?[0-9][0-9 ()\/-]{5,27}$/'], 'address' => 'nullable|string|max:500',
            'note' => 'nullable|string|max:1000', 'payment' => 'required|in:bank,contact', 'terms' => 'accepted',
        ]);
        if ($data['payment'] === 'bank' && (empty($settings['bank_account']) || empty($settings['business_name']))) {
            throw ValidationException::withMessages(['payment' => 'Uplata na račun trenutno nije dostupna.']);
        }
        if (app()->isProduction() && (!config('shop.accept_orders') || blank($settings['terms'] ?? null)
            || !in_array(config('mail.default'), ['smtp', 'sendmail'], true))) {
            throw ValidationException::withMessages(['checkout' => 'Poručivanje trenutno nije dostupno.']);
        }
        $token = Str::random(64);
        $reference = 'GS-' . Str::upper(Str::random(12));
        DB::transaction(function () use ($request, $data, $token, $reference, $settings) {
            $lines = $this->lines($request, true);
            if ($lines->isEmpty() || $lines->contains(fn ($line) => !$line->can_buy)) {
                throw ValidationException::withMessages(['cart' => 'Proverite dostupnost stavki u korpi.']);
            }
            $physical = $lines->contains('kind', 'physical');
            if ($physical && (blank($data['address'] ?? null) || blank($data['name'] ?? null))) {
                throw ValidationException::withMessages(['address' => 'Unesite ime, prezime i adresu za isporuku fizičkih proizvoda.']);
            }
            $id = DB::table('orders')->insertGetId([
                'email' => $data['email'], 'phone' => $data['phone'], 'payment' => $data['payment'],
                'name' => $physical ? $data['name'] : '', 'address' => $physical ? $data['address'] : null, 'note' => $data['note'] ?? null,
                'reference' => $reference,
                'access_hash' => hash('sha256', $token), 'status' => $data['payment'] === 'bank' ? 'awaiting' : 'contact',
                'total' => $lines->sum(fn ($line) => $line->price * $line->quantity),
                'terms_version' => isset($settings['terms']) ? hash('sha256', $settings['terms']) : null,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach ($lines as $line) {
                DB::table('order_items')->insert([
                    'order_id' => $id, 'variant_id' => $line->id, 'name' => $line->name,
                    'kind' => $line->kind, 'options' => $line->options, 'quantity' => $line->quantity,
                    'price' => $line->price, 'cost' => $line->cost,
                ]);
                if ($line->stock !== null) {
                    DB::table('variants')->where('id', $line->id)->decrement('stock', $line->quantity);
                }
            }

            $this->queueInternalNotice($id, 'new', [
                $settings['operations_email'] ?? config('shop.operations_email'),
                $settings['store_orders_email'] ?? config('shop.store_orders_email'),
            ]);

            if (in_array(config('mail.default'), ['smtp', 'sendmail'], true)) {
                $job = (new \App\Jobs\SendOrderNotice($data['email'], $reference, $token))
                    ->onConnection('shop-delivery')->beforeCommit();
                \Illuminate\Support\Facades\Bus::dispatch($job);
            }
        }, 3);
        \App\Shop\Telegram::newOrder($reference, $data['email'], $data['phone'], Catalog::money((int) DB::table('orders')->where('reference', $reference)->value('total')));
        $request->session()->forget('cart');
        return redirect()->route('order', $token);
    }

    public function order(string $token)
    {
        $order = DB::table('orders')->where('access_hash', hash('sha256', $token))->first();
        abort_unless($order, 404);
        $items = DB::table('order_items')->where('order_id', $order->id)->get();
        $encrypted = $order->status === 'delivered' ? DB::table('deliveries')->where('order_id', $order->id)->value('payload') : null;
        $delivery = $encrypted ? Crypt::decryptString($encrypted) : null;
        return response()->view('shop.order', [
            'order' => $order, 'items' => $items, 'delivery' => $delivery, 'shop' => Catalog::settings(),
        ], 200, ['Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'no-referrer']);
    }

    public function service(Request $request)
    {
        $data = $request->validate(['name' => 'required|string|max:120', 'email' => 'required|email|max:190', 'phone' => 'required|string|max:40', 'device' => 'required|string|max:120', 'description' => 'required|string|max:2000']);
        $token = Str::random(64);
        $serviceRef = 'SR-' . Str::upper(Str::random(10));
        DB::transaction(function () use ($data, $token, $serviceRef) {
            $id = DB::table('service_requests')->insertGetId([
                ...$data, 'reference' => $serviceRef,
                'access_hash' => hash('sha256', $token), 'status' => 'submitted', 'created_at' => now(), 'updated_at' => now(),
            ]);
            $recipient = DB::table('shop_settings')->where('key', 'operations_email')->value('value')
                ?? config('shop.operations_email');
            $this->queueInternalNotice($id, 'service', [$recipient]);
        }, 3);
        \App\Shop\Telegram::newService($serviceRef, $data['device'], $data['email'], $data['phone'], $data['name']);
        return redirect()->route('service.track', $token);
    }

    private function queueInternalNotice(int $id, string $event, array $addresses): void
    {
        $recipients = array_values(array_unique(array_filter($addresses)));
        if ($recipients === []) {
            return;
        }

        $job = (new \App\Jobs\SendPaidOrderNotice($id, $recipients, $event))
            ->onConnection('shop-delivery')->beforeCommit();
        \Illuminate\Support\Facades\Bus::dispatch($job);
    }

    public function findService(Request $request)
    {
        $input = $request->validate(['code' => 'required|string|max:32'])['code'];
        $code = strtoupper(preg_replace('/[\s-]+/', '', $input));
        $token = preg_match('/^SR[A-Z0-9]{10}$/D', $code) ? 'SR-'.substr($code, 2) : $code;
        if ((!preg_match('/^\d{16}$/D', $token) && !preg_match('/^SR-[A-Z0-9]{10}$/D', $token))
            || !$this->findTrackingRecord($token)) {
            throw ValidationException::withMessages(['code' => 'Proverite oznaku. Praćenje po oznaci SR dostupno je nakon potvrde prijema uređaja.']);
        }

        return redirect()->route('service.track', $token);
    }

    private function findTrackingRecord(string $token): ?object
    {
        $query = DB::table('service_requests');
        if (preg_match('/^SR-[A-Z0-9]{10}$/D', $token)) {
            return $query->where('reference', $token)->whereNotNull('received_at')->first();
        }

        $field = preg_match('/^\d{16}$/D', $token) ? 'tracking_hash' : 'access_hash';

        return $query->where($field, hash('sha256', $token))->first();
    }

    public function trackService(string $token)
    {
        $service = $this->findTrackingRecord($token);
        abort_unless($service, 404);
        $serviceUpdates = $service->received_at
            ? DB::table('service_updates')->where('service_request_id', $service->id)->latest('id')->get()
            : collect();

        return response()->view('shop.service', compact('service', 'serviceUpdates'), 200,
            ['Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'no-referrer']);
    }
}
