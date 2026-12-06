<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('products', fn (Blueprint $table) => $table->json('supplier_gallery')->nullable());
        Schema::table('variants', fn (Blueprint $table) => $table->decimal('supplier_retail_price', 14, 4)->nullable());
    }

    public function down(): void
    {
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('supplier_gallery'));
        Schema::table('variants', fn (Blueprint $table) => $table->dropColumn('supplier_retail_price'));
    }
};
