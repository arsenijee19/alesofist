<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('service_requests', function (Blueprint $table) {
            $table->string('tracking_hash', 64)->nullable()->unique();
            $table->timestamp('received_at')->nullable();
        });
        Schema::create('service_updates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_request_id')->constrained();
            $table->foreignId('user_id')->constrained();
            $table->string('status', 32);
            $table->text('message')->nullable();
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_updates');
        Schema::table('service_requests', function (Blueprint $table) {
            $table->dropUnique(['tracking_hash']);
            $table->dropColumn(['tracking_hash', 'received_at']);
        });
    }
};
