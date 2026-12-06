<?php

namespace App\Shop;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class Admin
{
    private const SECTIONS = [
        'pregled' => 'Pregled', 'proizvodi' => 'Proizvodi', 'kategorije' => 'Kategorije',
        'porudzbine' => 'Porudžbine', 'servis' => 'Servis', 'uvoz' => 'MerchantPro',
        'podesavanja' => 'Podešavanja',
    ];

    public function loginPage()
    {
        return view('shop.login');
    }

    public function login(Request $request)
    {
        $data = $request->validate(['email' => 'required|email', 'password' => 'required|string|max:200']);
        if (!Auth::attempt([...$data, 'role' => 'admin'])) {
            throw ValidationException::withMessages(['email' => 'Proverite podatke za prijavu.']);
        }
        $request->session()->regenerate();
        return redirect()->route('admin');
    }

    public function index(Request $request, string $section = 'pregled')
    {
        abort_unless($request->user()->role === 'admin', 403);
        abort_unless(isset(self::SECTIONS[$section]), 404);
        $id = $request->integer('id');
        $productRows = $section === 'proizvodi' ? $this->productRows($request) : null;
        $quickVariants = $productRows ? DB::table('variants as v')->join('products as p', 'p.id', '=', 'v.product_id')
            ->whereIn('v.product_id', $productRows->pluck('id'))->where('v.active', true)
            ->where(fn ($q) => $q->whereNull('p.supplier')->orWhere('v.available', true))
            ->select('v.id', 'v.product_id', 'v.price', 'v.options', 'v.supplier_retail_price')
            ->selectRaw(VariantPricing::priceSql().' AS sale_price', [VariantPricing::markup(Catalog::settings())])
            ->orderBy('v.id')->get()->groupBy('product_id') : collect();
        $data = match ($section) {
            'pregled' => [
                'metrics' => [
                    'Aktivni proizvodi' => DB::table('products')->where('active', true)->count(),
                    'Porudžbine' => DB::table('orders')->where('demo', false)->count(),
                    'Uplate za proveru' => DB::table('orders')->where('status', 'awaiting')->count(),
                    'Novi servisni zahtevi' => DB::table('service_requests')->whereIn('status', ['submitted', 'awaiting_device'])->count(),
                ],
                'financials' => DB::table('order_items as i')->join('orders as o', 'o.id', '=', 'i.order_id')
                    ->whereIn('o.status', ['paid', 'delivered'])->where('o.demo', false)
                    ->selectRaw('coalesce(sum(i.price*i.quantity),0) as revenue, coalesce(sum(case when i.cost is not null then (cast(i.price as signed)-cast(i.cost as signed))*i.quantity else 0 end),0) as margin')->first(),
            ],
            'proizvodi' => [
                'rows' => $productRows, 'quickVariants' => $quickVariants,
                'product' => $id ? DB::table('products')->find($id) : null,
                'variants' => DB::table('variants')->where('product_id', $id)->get(),
            ],
            'kategorije' => ['rows' => DB::table('categories')->orderBy('name')->get()],
            'porudzbine' => [
                'rows' => $this->operationalRows($request, false),
                'statusCounts' => $this->statusCounts('orders'),
                'order' => $id ? DB::table('orders')->find($id) : null,
                'items' => DB::table('order_items')->where('order_id', $id)->get(),
                'internalNotes' => DB::table('order_internal_notes as n')->join('users as u', 'u.id', '=', 'n.user_id')
                    ->where('n.order_id', $id)->latest('n.id')->get(['n.body', 'n.created_at', 'u.name']),

                'deliveryState' => DB::table('deliveries')->where('order_id', $id)->first(['email_status', 'email_sent_at']),
                'procurement' => DB::table('supplier_orders')->where('order_id', $id)->first(),
            ],
            'servis' => [
                'rows' => $this->operationalRows($request, true),
                'statusCounts' => $this->statusCounts('service_requests'),
                'serviceCase' => $id ? $this->serviceDetails($id) : null,
                'serviceUpdates' => DB::table('service_updates')->where('service_request_id', $id)->latest('id')->get(),
            ],
            'uvoz' => ['configured' => (bool) (config('services.merchantpro.key') && config('services.merchantpro.secret'))],
            default => [],
        };
        return response()->view('shop.admin', [
            ...$data, 'section' => $section, 'sections' => self::SECTIONS,
            'categories' => DB::table('categories')->orderBy('name')->get(), 'settings' => Catalog::settings(),
        ], 200, ['Cache-Control' => 'private, no-store']);
    }

    private function statusCounts(string $table): array
    {
        return DB::table($table)->select('status')->selectRaw('COUNT(*) AS total')
            ->groupBy('status')->pluck('total', 'status')->all();
    }

    private function operationalRows(Request $request, bool $service)
    {
        $statuses = $service ? array_keys(ServiceStatus::LABELS) : ['awaiting', 'contact', 'paid', 'delivered', 'cancelled'];
        $filters = $request->validate([
            'q' => 'nullable|string|max:120',
            'status' => ['nullable', Rule::in($statuses)],
            'from' => 'nullable|date_format:Y-m-d',
            'to' => 'nullable|date_format:Y-m-d',
            'sort' => 'nullable|in:newest,oldest,updated',
            'per_page' => 'nullable|in:20,50,100',
        ]);
        if (isset($filters['from'], $filters['to']) && $filters['from'] > $filters['to']) {
            throw ValidationException::withMessages(['to' => 'Datum „Do“ mora biti isti ili posle datuma „Od“.']);
        }

        $table = $service ? 'service_requests' : 'orders';
        $fields = $service ? ['reference', 'device', 'name', 'email', 'phone'] : ['reference', 'name', 'email', 'phone'];
        $query = DB::table($table);
        if ($term = trim($filters['q'] ?? '')) {
            if (preg_match('/^#([1-9][0-9]{0,14})$/D', $term, $id)) {
                $query->where('id', (int) $id[1]);
            } elseif (preg_match($service ? '/^SR-?[A-Z0-9]{10}$/D' : '/^GS-?[A-Z0-9]{12}$/D', strtoupper($term))) {
                $reference = strtoupper(str_replace('-', '', $term));
                $query->where('reference', substr($reference, 0, 2).'-'.substr($reference, 2));
            } else {
                $query->where(function ($q) use ($term, $table, $fields, $service) {
                    $pattern = '%'.strtr($term, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
                    foreach ($fields as $field) {
                        $q->orWhereRaw("$field LIKE ? ESCAPE '!'", [$pattern]);
                    }
                    if (ctype_digit($term) && strlen($term) <= 15) {
                        $q->orWhere('id', (int) $term);
                    }
                    if (!$service) {
                        $q->orWhereExists(fn ($items) => $items->selectRaw('1')->from('order_items')
                            ->whereColumn('order_items.order_id', "$table.id")
                            ->whereRaw("order_items.name LIKE ? ESCAPE '!'", [$pattern]));
                    }
                });
            }
        }

        $query->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status));
        if (isset($filters['from'])) {
            $from = \Carbon\CarbonImmutable::parse($filters['from'], 'Europe/Belgrade')->startOfDay()->utc();
            $query->where('created_at', '>=', $from);
        }
        if (isset($filters['to'])) {
            $until = \Carbon\CarbonImmutable::parse($filters['to'], 'Europe/Belgrade')->startOfDay()->addDay()->utc();
            $query->where('created_at', '<', $until);
        }
        match ($filters['sort'] ?? 'newest') {
            'oldest' => $query->oldest('id'),
            'updated' => $query->latest('updated_at')->latest('id'),
            default => $query->latest('id'),
        };

        return $query->paginate((int) ($filters['per_page'] ?? 20))->withQueryString();
    }

    private function productRows(Request $request)
    {
        $price = VariantPricing::priceSql();
        $cost = VariantPricing::costSql();
        $markup = VariantPricing::markup(Catalog::settings());
        $query = DB::table('products as p')->join('categories as c', 'c.id', '=', 'p.category_id')
            ->select('p.*', 'c.name as category_name')
            ->selectSub(DB::table('variants as v')->selectRaw('count(*)')->whereColumn('v.product_id', 'p.id')
                ->where('v.active', true)->where('v.available', true)
                ->where(fn ($v) => $v->whereNull('v.stock')->orWhere('v.stock', '>', 0))
                ->whereRaw("($price) > 0 AND (v.price > 0 OR ($cost) <= ($price) OR (p.supplier IS NULL AND v.cost IS NULL))",
                    [$markup, $markup]), 'sellable_variants');
        $filters = $request->validate([
            'q' => 'nullable|string|max:120', 'category' => 'nullable|integer|min:1', 'visibility' => 'nullable|in:active,hidden',
        ]);
        $query->when($filters['q'] ?? null, function ($q, $term) {
            $term = trim($term);
            if (preg_match('/^#([1-9][0-9]{0,14})$/D', $term, $match)) {
                $q->where('p.id', (int) $match[1]);
                return;
            }

            $pattern = '%'.strtr($term, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $q->where(fn ($match) => $match->whereRaw("p.name LIKE ? ESCAPE '!'", [$pattern])
                ->orWhereRaw("p.slug LIKE ? ESCAPE '!'", [$pattern])
                ->when(ctype_digit($term), fn ($ids) => $ids->orWhere('p.remote_id', $term)));
        })
            ->when($filters['category'] ?? null, fn ($q, $category) => $q->where('p.category_id', $category))
            ->when($filters['visibility'] ?? null, fn ($q, $visibility) => $q->where('p.active', $visibility === 'active'));

        return $query->orderBy('c.name')->orderBy('p.name')->orderBy('p.id')->paginate(24)->withQueryString();
    }

    public function action(Request $request, string $action)
    {
        abort_unless($request->user()->role === 'admin', 403);
        if ($action === 'logout') {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            return redirect()->route('home');
        }
        if ($action === 'quick-product' || $action === 'quick-price') {
            return $this->quickCatalogEdit($request, $action);
        }
        if ($action === 'service-send-address') {
            return $this->sendServiceAddress($request);
        }
        if ($action === 'test-email') {
            abort_unless(in_array(config('mail.default'), ['smtp', 'sendmail'], true), 422);
            try {
                \Illuminate\Support\Facades\Mail::raw('Ovo je probna poruka iz GameStore administracije.',
                    fn ($message) => $message->to($request->user()->email)->subject('GameStore | Provera email isporuke'));
            } catch (\Throwable) {
                return back()->withErrors(['mail' => 'Transport nije prihvatio probnu poruku. Proverite SMTP podešavanja.']);
            }
            return back()->with('success', 'Transport je prihvatio probnu poruku. Proverite inbox administratorskog naloga.');
        }
        if ($action === 'import' || $action === 'connection') {
            try {
                $api = app(MerchantPro::class);
                if ($action === 'connection') {
                    $api->get('products', ['limit' => 1]);
                } else {
                    $data = $request->validate(['remote_id' => 'required|integer|min:1', 'kind' => ['required', Rule::in(array_keys(Catalog::KINDS))], 'platform' => 'required|string|max:40']);
                    $api->import($data['remote_id'], $data['kind'], $data['platform']);
                }
            } catch (\RuntimeException | \Illuminate\Http\Client\ConnectionException $exception) {
                if ($exception instanceof ValidationException) {
                    throw $exception;
                }
                return back()->withErrors(['api' => 'Zahtev prema MerchantPro API-ju nije uspeo. Proverite pristup i ID proizvoda.']);
            }
            return back()->with('success', $action === 'connection' ? 'Konekcija je uspešna.' : 'Proizvod i varijante su uvezeni.');
        }

        if (in_array($action, ['procure', 'procurement-status'], true)) {
            try {
                $gateway = app(ResellerGateway::class);
                if ($action === 'procure') {
                    $gateway->procure($request->integer('id'));
                } else {
                    $gateway->refresh($request->integer('id'));
                }
            } catch (\RuntimeException $exception) {
                return back()->withErrors(['procurement' => $exception->getMessage()]);
            } catch (\Illuminate\Http\Client\ConnectionException) {
                return back()->withErrors(['procurement' => 'Dobavljački servis nije dostupan.']);
            }
            return back()->with('success', 'Dobavljački status je ažuriran.');
        }

        DB::transaction(function () use ($request, $action) {
            $id = $request->integer('id');
            $changes = match ($action) {
                'product' => $this->saveProduct($request, $id),
                'variant' => $this->saveVariant($request, $id),
                'category' => $this->saveCategory($request, $id),
                'order' => $this->saveOrder($request, $id),
                'order-details' => $this->saveOrderDetails($request, $id),
                'order-note' => $this->addOrderNote($request, $id),
                'service' => $this->saveService($request, $id),
                'settings' => $this->saveSettings($request),
                default => abort(404),
            };
            DB::table('shop_audit')->insert([
                'user_id' => $request->user()->id, 'action' => $action, 'reference' => (string) $id,
                'changes' => json_encode($changes, JSON_THROW_ON_ERROR), 'created_at' => now(),
            ]);
        }, 3);
        return back()->with('success', 'Izmene su sačuvane.');
    }

    private function quickCatalogEdit(Request $request, string $action)
    {
        $id = $request->validate(['id' => 'required|integer|min:1'])['id'];
        $changes = DB::transaction(function () use ($request, $action, $id) {
            if ($action === 'quick-product') {
                $field = $request->validate(['field' => 'required|in:name,visibility'])['field'];
                $product = DB::table('products')->where('id', $id)->lockForUpdate()->first();
                abort_unless($product, 404);

                if ($field === 'name') {
                    $name = ShopCopy::clean($request->validate(['value' => 'required|string|max:180'])['value']);
                    $updates = ['name' => $name];
                } else {
                    $mode = $request->validate(['value' => 'required|in:auto,show,hide'])['value'];
                    $updates = ['active' => $mode === 'show'];
                    if ($product->supplier === 'merchantpro') {
                        $updates['visibility_override'] = $mode === 'auto' ? null : $mode === 'show';
                        if ($mode === 'auto') {
                            $updates['active'] = MerchantPro::visible(json_decode($product->supplier_data ?? '{}', true) ?: []);
                        }
                    } elseif ($mode === 'auto') {
                        abort(422, 'Automatska vidljivost je dostupna za MerchantPro artikle.');
                    }
                }
                DB::table('products')->where('id', $id)->update([...$updates, 'updated_at' => now()]);
            } else {
                $amount = $request->validate(['value' => 'nullable|regex:/^[0-9]{1,8}(?:[.,][0-9]{1,2})?$/'])['value'] ?? null;
                $variant = DB::table('variants')->where('id', $id)->lockForUpdate()->first();
                abort_unless($variant, 404);
                $updates = ['price' => Catalog::parseMoney($amount ?? '0'), 'markup_bps' => null, 'markup_fixed' => 0];
                DB::table('variants')->where('id', $id)->update([...$updates, 'updated_at' => now()]);
            }

            DB::table('shop_audit')->insert([
                'user_id' => $request->user()->id, 'action' => $action, 'reference' => (string) $id,
                'changes' => json_encode($updates, JSON_THROW_ON_ERROR), 'created_at' => now(),
            ]);

            return $updates;
        }, 3);

        return response()->json($changes);
    }

    private function saveProduct(Request $request, int $id): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:180', 'slug' => ['required', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', 'max:190', Rule::unique('products')->ignore($id)],
            'category_id' => 'required|exists:categories,id', 'description' => 'nullable|string|max:30000',
            'platform' => 'required|string|max:40', 'kind' => ['required', Rule::in(array_keys(Catalog::KINDS))],
            'image' => 'nullable|url:https|max:1000',
        ]);
        $data['active'] = $request->boolean('active');
        $data['updated_at'] = now();
        if ($id) {
            $product = DB::table('products')->where('id', $id)->lockForUpdate()->first();
            abort_unless($product, 404);
            if ($product->supplier === 'merchantpro') {
                $mode = $request->validate(['visibility_mode' => 'required|in:auto,show,hide'])['visibility_mode'];
                $data['visibility_override'] = match ($mode) {'auto' => null, 'show' => true, 'hide' => false};
                $data['active'] = $data['visibility_override'] ?? MerchantPro::visible(json_decode($product->supplier_data ?? '{}', true) ?: []);
                $data['category_id'] = $product->category_id;
            }
            DB::table('products')->where('id', $id)->update($data);
        } else {
            $id = DB::table('products')->insertGetId([...$data, 'created_at' => now()]);
        }
        return ['product_id' => $id, 'active' => $data['active']];
    }

    private function saveCategory(Request $request, int $id): array
    {
        $data = $request->validate(['name' => 'required|string|max:120', 'slug' => ['required', 'alpha_dash:ascii', 'max:120', Rule::unique('categories')->ignore($id)]]);
        $data['active'] = $request->boolean('active');
        if ($id) {
            abort_unless(DB::table('categories')->where('id', $id)->exists(), 404);
            DB::table('categories')->where('id', $id)->update($data);
        } else {
            $id = DB::table('categories')->insertGetId($data);
        }
        return ['category_id' => $id, 'active' => $data['active']];
    }

    private function saveVariant(Request $request, int $id): array
    {
        $data = $request->validate([
            'product_id' => 'required|exists:products,id', 'sku' => 'nullable|string|max:120',
            'options' => 'nullable|json|max:2000', 'price' => 'nullable|regex:/^[0-9]{1,8}(?:[.,][0-9]{1,2})?$/',
            'cost' => 'nullable|regex:/^[0-9]{1,8}(?:[.,][0-9]{1,2})?$/',
            'markup_bps' => 'nullable|integer|min:0|max:100000', 'markup_fixed' => 'nullable|regex:/^[0-9]{1,8}(?:[.,][0-9]{1,2})?$/',
            'stock' => 'nullable|integer|min:0|max:1000000',
        ]);
        $product = DB::table('products')->find($data['product_id']);
        $query = DB::table('variants')->where('product_id', $product->id)->where('id', $id);
        $before = $id ? $query->lockForUpdate()->first() : null;
        abort_if($id && !$before, 404);
        abort_if($product->supplier && !$before, 422);
        $options = json_decode($data['options'] ?? '{}');
        if (!$options instanceof \stdClass || collect((array) $options)->contains(fn ($value, $key) => !is_string($value) || trim($value) === '' || trim($key) === '')) {
            throw ValidationException::withMessages(['options' => 'Atributi moraju biti JSON objekat sa tekstualnim nazivima i vrednostima.']);
        }
        $cost = isset($data['cost']) ? Catalog::parseMoney($data['cost']) : null;
        $fixed = Catalog::parseMoney($data['markup_fixed'] ?? '0');
        $bps = $data['markup_bps'] ?? null;
        $price = $cost !== null && $bps !== null ? Catalog::markedPrice($cost, $bps, $fixed) : Catalog::parseMoney($data['price'] ?? '0');
        $values = [
            'price' => $price, 'cost' => $cost, 'markup_bps' => $bps, 'markup_fixed' => $fixed,
            'active' => $request->boolean('active'), 'updated_at' => now(),
        ];
        if (!$product->supplier) {
            $values += ['sku' => $data['sku'] ?? null, 'options' => json_encode($options, JSON_THROW_ON_ERROR),
                'stock' => $data['stock'] ?? null, 'available' => $request->boolean('available')];
        }
        if ($id) {
            $query->update($values);
        } else {
            $id = DB::table('variants')->insertGetId([...$values, 'product_id' => $product->id, 'created_at' => now()]);
        }
        return ['variant_id' => $id, 'previous_price' => $before?->price, 'price' => $price, 'previous_cost' => $before?->cost, 'cost' => $cost];
    }

    private function saveOrderDetails(Request $request, int $id): array
    {
        $values = $request->validate([
            'name' => 'nullable|string|max:120', 'email' => 'required|email:rfc|max:190',
            'phone' => 'required|string|max:30', 'address' => 'nullable|string|max:500',
            'note' => 'nullable|string|max:1000',
        ]);
        $order = DB::table('orders')->where('id', $id)->lockForUpdate()->first();
        abort_unless($order, 404);
        $sending = DB::table('deliveries')->where('order_id', $id)->where('email_status', 'queued')->exists();
        if ($sending && $values['email'] !== $order->email) {
            throw ValidationException::withMessages(['email' => 'Email možete promeniti po završetku tekućeg slanja.']);
        }

        $values['name'] = $values['name'] ?? '';
        DB::table('orders')->where('id', $id)->update([...$values, 'updated_at' => now()]);

        return ['fields' => array_keys($values)];
    }

    private function addOrderNote(Request $request, int $id): array
    {
        $body = $request->validate(['internal_note' => 'required|string|max:3000'])['internal_note'];
        abort_unless(DB::table('orders')->where('id', $id)->exists(), 404);
        $note = DB::table('order_internal_notes')->insertGetId([
            'order_id' => $id, 'user_id' => $request->user()->id, 'body' => $body, 'created_at' => now(),
        ]);

        return ['note_id' => $note];
    }

    private function saveOrder(Request $request, int $id): array
    {
        $data = $request->validate(['status' => 'required|in:paid,cancelled,delivered', 'delivery' => 'nullable|string|max:30000']);
        $order = DB::table('orders')->where('id', $id)->lockForUpdate()->first();
        abort_unless($order, 404);
        $allowed = match ($order->status) {
            'awaiting', 'contact' => ['paid', 'cancelled'],
            'paid' => ['delivered'],
            default => [],
        };
        abort_unless(in_array($data['status'], $allowed, true), 409);
        if ($data['status'] === 'cancelled') {
            foreach (DB::table('order_items')->where('order_id', $id)->orderBy('variant_id')->get() as $item) {
                DB::table('variants')->where('id', $item->variant_id)->whereNotNull('stock')->increment('stock', $item->quantity);
            }
        }
        if ($data['status'] === 'delivered') {
            $digital = DB::table('order_items')->where('order_id', $id)
                ->whereNotIn('kind', ['physical', 'service'])->exists();
            if ($digital) {
                return $this->queueDelivery($id, $data['delivery'] ?? null);
            }
        }
        DB::table('orders')->where('id', $id)->update(['status' => $data['status'], 'updated_at' => now()]);
        if ($data['status'] === 'paid') {
            $recipient = DB::table('shop_settings')->where('key', 'paid_order_notification_email')->value('value');
            if (filled($recipient)) {
                $job = (new \App\Jobs\SendPaidOrderNotice($id, $recipient))->onConnection('shop-delivery')->beforeCommit();
                \Illuminate\Support\Facades\Bus::dispatch($job);
            }
        }

        return ['from' => $order->status, 'to' => $data['status']];
    }

    private function queueDelivery(int $id, ?string $payload): array
    {
        $existing = DB::table('deliveries')->where('order_id', $id)->first();
        abort_if($existing && $existing->email_status !== 'failed', 409);
        if (!$existing && blank($payload)) {
            throw ValidationException::withMessages(['delivery' => 'Unesite podatke koje kupac treba da dobije emailom.']);
        }

        if ($existing) {
            DB::table('deliveries')->where('order_id', $id)->update(['email_status' => 'queued', 'updated_at' => now()]);
        } else {
            DB::table('deliveries')->insert([
                'order_id' => $id, 'payload' => Crypt::encryptString($payload), 'email_status' => 'queued',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        // Persist the queue entry in the same database transaction as the delivery.
        $job = (new \App\Jobs\SendDigitalDelivery($id))->onConnection('shop-delivery')->beforeCommit();
        \Illuminate\Support\Facades\Bus::dispatch($job);

        return ['from' => 'paid', 'to' => 'delivery_queued'];
    }

    private function serviceDetails(int $id): ?object
    {
        return DB::table('service_requests')->where('id', $id)->select('service_requests.*')
            ->selectSub(DB::table('shop_audit')->selectRaw('MAX(created_at)')
                ->where('action', 'service-send-address')->whereColumn('reference', 'service_requests.reference'), 'address_sent_at')
            ->first();
    }

    private function saveService(Request $request, int $id): array
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(array_keys(ServiceStatus::LABELS))],
            'message' => 'nullable|string|max:3000',
        ]);
        $row = DB::table('service_requests')->where('id', $id)->lockForUpdate()->first();
        abort_unless($row, 404);

        $status = $data['status'];
        $message = $data['message'] ?? null;
        $confirm = !$row->tracking_hash && $status === 'received';
        if (!$row->tracking_hash && !$confirm && (filled($message) || in_array($status, ServiceStatus::AFTER_RECEIPT, true))) {
            throw ValidationException::withMessages(['status' => 'Prvo potvrdite prijem uređaja.']);
        }
        if ($row->tracking_hash && !in_array($status, ServiceStatus::AFTER_RECEIPT, true)) {
            throw ValidationException::withMessages(['status' => 'Za primljeni uređaj izaberite status obrade.']);
        }
        if (!$confirm && $row->status === $status && blank($message)) {
            return ['status' => $status, 'changed' => false];
        }

        $changes = ['status' => $status, 'updated_at' => now()];
        $code = null;
        if ($confirm) {
            do {
                $code = (string) random_int(1000000000000000, 9999999999999999);
                $hash = hash('sha256', $code);
            } while (DB::table('service_requests')->where('tracking_hash', $hash)->exists());

            $changes += ['tracking_hash' => $hash, 'received_at' => now()];
        }
        DB::table('service_requests')->where('id', $id)->update($changes);

        if ($confirm || $row->tracking_hash) {
            $updateId = DB::table('service_updates')->insertGetId([
                'service_request_id' => $id, 'user_id' => $request->user()->id, 'status' => $status,
                'message' => $message, 'created_at' => now(),
            ]);
            $job = (new \App\Jobs\SendServiceUpdate($updateId, $code))->onConnection('shop-delivery')->beforeCommit();
            \Illuminate\Support\Facades\Bus::dispatch($job);
        }

        return ['from' => $row->status, 'to' => $status, 'tracking_issued' => $confirm];
    }

    private function sendServiceAddress(Request $request)
    {
        $data = $request->validate(['id' => 'required|integer|min:1']);
        $service = DB::table('service_requests')->find($data['id']);
        abort_unless($service, 404);

        $settings = Catalog::settings();
        $city = ($settings['service_shipping_city'] ?? '') ?: 'Subotica';
        $recipient = $settings['service_shipping_recipient'] ?? '';
        $street = $settings['service_shipping_street'] ?? '';
        $postal = $settings['service_shipping_postal'] ?? '';
        $test = blank($recipient) || blank($street) || blank($postal);

        if ($test && !app()->environment('local', 'testing')) {
            return back()->withErrors(['service_address' => 'U Podešavanjima prvo unesite primaoca, ulicu, broj i poštanski broj.']);
        }
        if (!in_array(config('mail.default'), ['smtp', 'sendmail'], true)) {
            return back()->withErrors(['service_address' => 'Podesite SMTP ili Sendmail za slanje emaila kupcu.']);
        }

        $lock = \Illuminate\Support\Facades\Cache::lock('service-address:'.$service->id, 60);
        if (!$lock->get()) {
            return back()->withErrors(['service_address' => 'Slanje instrukcija za ovaj zahtev je već u toku.']);
        }
        try {
            $reference = $service->reference;
            $heading = $test ? 'PROBNA PORUKA: nemojte slati uređaj. Puna adresa još nije podešena.' : 'Uređaj pošaljite na sledeću adresu:';
            $address = $test ? $city : "$recipient\n$street\n$postal $city";
            $body = "Poštovani,\n\n$heading\n$address\n\n"
                ."Broj servisnog zahteva: $reference\n\n"
                ."1. Isključite uređaj i zaštitite ga od udaraca. Upotrebite čvrstu kutiju i popunite prazan prostor.\n"
                ."2. U paket stavite papir sa brojem servisnog zahteva.\n"
                ."3. Pošaljite paket bez otkupnine. Poštarinu (PTT) platite prilikom predaje paketa. Sačuvajte broj za praćenje.\n\n"
                ."Za pitanja pozovite +381 64 467 1806.";
            $subject = ($test ? '[TEST] ' : '').'GameStore | Adresa za servis '.$reference;
            $sent = \Illuminate\Support\Facades\Mail::raw($body, fn ($message) =>
                $message->to($service->email)->subject($subject));
            if ($sent === null) {
                return back()->withErrors(['service_address' => 'Email transport nije potvrdio slanje.']);
            }

            DB::table('shop_audit')->insert([
                'user_id' => $request->user()->id, 'action' => 'service-send-address', 'reference' => $reference,
                'changes' => json_encode(['test' => $test], JSON_THROW_ON_ERROR), 'created_at' => now(),
            ]);
        } catch (\Throwable) {
            return back()->withErrors(['service_address' => 'Slanje ili evidencija slanja nisu potvrđeni. Proverite SMTP pre ponovnog pokušaja.']);
        } finally {
            $lock->release();
        }

        return back()->with('success', $test ? 'Probni email sa instrukcijama je poslat.' : 'Instrukcije za slanje konzole su poslate.');
    }

    private function saveSettings(Request $request): array
    {
        $values = $request->validate([
            'business_name' => 'nullable|string|max:180', 'bank_recipient' => 'nullable|string|max:180',
            'bank_name' => 'nullable|string|max:120', 'bank_account' => 'nullable|string|max:40',
            'contact' => 'nullable|string|max:6000', 'terms' => 'nullable|string|max:30000',
            'privacy' => 'nullable|string|max:30000', 'claims' => 'nullable|string|max:30000',
            'paid_order_notification_email' => 'nullable|email:rfc|max:190',
            'service_shipping_recipient' => 'nullable|string|max:120|not_regex:/[\r\n]/',
            'service_shipping_street' => 'nullable|string|max:150|not_regex:/[\r\n]/',
            'service_shipping_postal' => 'nullable|digits:5',
            'service_shipping_city' => 'nullable|string|max:100|not_regex:/[\r\n]/',
            'supplier_markup_rsd' => 'nullable|regex:/^[0-9]{1,8}(?:[.,][0-9]{1,2})?$/',
            'operations_email' => 'required|email:rfc|max:190',
            'store_orders_email' => 'nullable|email:rfc|max:190',
            'hero_title' => 'nullable|string|max:110', 'hero_text' => 'nullable|string|max:220',
        ]);
        if (isset($values['supplier_markup_rsd'])) {
            $values['supplier_markup_minor'] = (string) Catalog::parseMoney($values['supplier_markup_rsd']);
        }
        unset($values['supplier_markup_rsd']);

        foreach ($values as $key => $value) {
            DB::table('shop_settings')->updateOrInsert(['key' => $key], ['value' => $value ?? '']);
        }
        return ['fields' => array_keys($values)];
    }
}
