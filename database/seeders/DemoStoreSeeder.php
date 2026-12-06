<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class DemoStoreSeeder extends Seeder
{
    public function run(): void
    {
        abort_unless(app()->environment('local', 'testing'), 403);
        $categories = ['PS5 igre', 'PlayStation Plus', 'Xbox Game Pass', 'Poklon kartice', 'Konzole i oprema'];
        foreach ($categories as $label) {
            DB::table('categories')->updateOrInsert(['slug' => Str::slug($label)], ['name' => $label]);
        }
        $examples = [
            ['Demo · Avanturistička igra', 'PS5 igre', 'PS5', 'account', 499900],
            ['Demo · PlayStation Plus Extra', 'PlayStation Plus', 'PS5', 'subscription', 259900],
            ['Demo · Game Pass Ultimate', 'Xbox Game Pass', 'Xbox', 'subscription', 429900],
            ['Demo · Steam poklon kartica', 'Poklon kartice', 'PC', 'gift', 299900],
            ['Demo · Bežični kontroler', 'Konzole i oprema', 'PS5', 'physical', 849900],
            ['Demo · Trkačka igra', 'PS5 igre', 'PS5', 'code', 349900],
        ];
        foreach ($examples as [$name, $category, $platform, $type, $price]) {
            $slug = Str::slug($name);
            if (DB::table('products')->where('slug', $slug)->exists()) {
                continue;
            }
            $id = DB::table('products')->insertGetId([
                'name' => $name, 'slug' => $slug, 'kind' => $type, 'platform' => $platform,
                'category_id' => DB::table('categories')->where('slug', Str::slug($category))->value('id'),
                'description' => 'Demonstracioni proizvod za proveru kataloga i poručivanja.',
                'active' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('variants')->insert([
                'product_id' => $id, 'price' => $price, 'cost' => $price - 50000, 'stock' => $type === 'physical' ? 10 : null,
                'options' => $type === 'account' ? '{"Način igranja":"Sa Vašeg naloga"}' : '{}',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            if ($type === 'account') {
                DB::table('variants')->insert([
                    'product_id' => $id, 'price' => $price - 100000, 'cost' => $price - 150000,
                    'options' => '{"Način igranja":"Sa dobijenog naloga"}', 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
    }
}
