<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('softphone_events', function (Blueprint $table) {
            $table->id();
            // null for a failed sign-in, which belongs to no tenant yet
            $table->foreignUlid('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUlid('softphone_device_id')->nullable()->constrained()->nullOnDelete();
            $table->string('event', 64);
            $table->json('context')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('correlation_id', 64)->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['tenant_id', 'created_at']);
            $table->index('softphone_device_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('softphone_events');
    }
};
