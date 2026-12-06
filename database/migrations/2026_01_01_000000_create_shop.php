<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->string('role')->default('customer'));
        Schema::create('categories', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->string('slug')->unique(); $t->boolean('active')->default(true);
        });
        Schema::create('products', function (Blueprint $t) {
            $t->id(); $t->foreignId('category_id')->constrained();
            $t->string('name'); $t->string('slug')->unique(); $t->text('description')->nullable();
            $t->string('platform'); $t->string('kind'); $t->string('image', 1000)->nullable();
            $t->string('supplier')->nullable(); $t->string('remote_id')->nullable();
            $t->json('supplier_data')->nullable(); $t->unique(['supplier', 'remote_id']);
            $t->boolean('active')->default(false); $t->timestamps();
        });
        Schema::create('variants', function (Blueprint $t) {
            $t->id(); $t->foreignId('product_id')->constrained(); $t->string('sku')->nullable();
            $t->string('remote_id')->nullable(); $t->unique(['product_id', 'remote_id']);
            $t->json('options'); $t->unsignedBigInteger('price'); $t->unsignedBigInteger('cost')->nullable();
            $t->unsignedInteger('markup_bps')->nullable(); $t->unsignedBigInteger('markup_fixed')->default(0);
            $t->unsignedInteger('stock')->nullable(); $t->boolean('available')->default(true);
            $t->boolean('active')->default(true); $t->timestamps();
        });
        Schema::create('orders', function (Blueprint $t) {
            $t->id(); $t->string('reference')->unique(); $t->string('access_hash', 64)->unique();
            $t->string('name'); $t->string('email'); $t->string('phone'); $t->text('address')->nullable();
            $t->text('note')->nullable(); $t->string('payment'); $t->string('status')->index();
            $t->unsignedBigInteger('total'); $t->string('terms_version')->nullable(); $t->boolean('demo')->default(false);
            $t->timestamps();
        });
        Schema::create('order_items', function (Blueprint $t) {
            $t->id(); $t->foreignId('order_id')->constrained(); $t->foreignId('variant_id')->constrained();
            $t->string('name'); $t->string('kind'); $t->json('options'); $t->unsignedInteger('quantity');
            $t->unsignedBigInteger('price'); $t->unsignedBigInteger('cost')->nullable();
        });
        Schema::create('service_requests', function (Blueprint $t) {
            $t->id(); $t->string('reference')->unique(); $t->string('access_hash', 64)->unique();
            $t->string('name'); $t->string('email'); $t->string('phone'); $t->string('device');
            $t->text('description'); $t->string('status')->default('received'); $t->timestamps();
        });
        Schema::create('shop_settings', function (Blueprint $t) {
            $t->string('key')->primary(); $t->text('value');
        });
        Schema::create('shop_audit', function (Blueprint $t) {
            $t->id(); $t->foreignId('user_id')->constrained(); $t->string('action');
            $t->string('reference'); $t->json('changes'); $t->timestamp('created_at');
        });
        Schema::create('deliveries', function (Blueprint $t) {
            $t->id(); $t->foreignId('order_id')->unique()->constrained();
            $t->text('payload'); $t->timestamps();
        });
        Schema::create('supplier_orders', function (Blueprint $t) {
            $t->id(); $t->foreignId('order_id')->unique()->constrained();
            $t->string('request_key')->unique(); $t->string('remote_id')->nullable();
            $t->string('status'); $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['supplier_orders', 'deliveries', 'shop_audit', 'shop_settings', 'service_requests', 'order_items', 'orders', 'variants', 'products', 'categories'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('role'));
    }
};
