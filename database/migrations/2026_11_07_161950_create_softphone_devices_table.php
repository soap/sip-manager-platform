<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('softphone_devices', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // the extension the device was given; it stays a device of the user when the extension goes
            $table->foreignId('extension_id')->nullable()->constrained()->nullOnDelete();
            // the token the device signed in with; revoking the device deletes it
            $table->foreignId('personal_access_token_id')->nullable()->constrained()->nullOnDelete();
            $table->string('installation_id', 64);
            $table->string('device_name');
            $table->string('platform', 16);
            $table->string('app_version', 32)->nullable();
            $table->string('os_version', 64)->nullable();
            $table->json('capabilities')->nullable();
            $table->string('status', 16)->default('active');
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'user_id', 'installation_id']);
            $table->index(['tenant_id', 'extension_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('softphone_devices');
    }
};
