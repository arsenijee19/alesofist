<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        foreach (['orders', 'service_requests'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->index(['status', 'id']);
                $table->index('created_at');
                $table->index(['updated_at', 'id']);
            });
        }
    }

    public function down(): void
    {
        foreach (['orders', 'service_requests'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropIndex(['status', 'id']);
                $table->dropIndex(['created_at']);
                $table->dropIndex(['updated_at', 'id']);
            });
        }
    }
};
