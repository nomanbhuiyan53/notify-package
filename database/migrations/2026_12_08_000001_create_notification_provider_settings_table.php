<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notification_provider_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('channel');
            $table->string('provider');
            $table->string('tenant_id')->nullable()->index();
            $table->string('scope')->default('global');
            $table->text('credentials');
            $table->boolean('enabled')->default(true);
            $table->timestamps();
            $table->unique(['channel', 'scope']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_provider_settings');
    }
};
