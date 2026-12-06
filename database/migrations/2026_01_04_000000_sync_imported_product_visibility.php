<?php

use App\Shop\MerchantPro;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('products', fn (Blueprint $table) => $table->boolean('visibility_override')->nullable());

        DB::table('products')->where('supplier', 'merchantpro')->whereNotNull('supplier_data')
            ->select('id', 'supplier_data')->chunkById(100, function ($products) {
                foreach ($products as $product) {
                    $payload = json_decode($product->supplier_data, true);
                    if (is_array($payload)) {
                        DB::table('products')->where('id', $product->id)->update(['active' => MerchantPro::visible($payload)]);
                    }
                }
            });
    }

    public function down(): void
    {
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('visibility_override'));
    }
};
