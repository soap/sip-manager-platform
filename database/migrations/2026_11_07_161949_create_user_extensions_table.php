<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_extensions', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // deleting the extension takes it away from its user
            $table->foreignId('extension_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            // an extension belongs to one person; a person may have several (the softphone uses the first)
            $table->unique('extension_id');
            $table->index(['tenant_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_extensions');
    }
};
