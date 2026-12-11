<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sites', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('url', 500)->nullable();
            $table->boolean('is_active')->default(true);

            // Current state
            $table->string('status', 20)->default('pending')->index();
            $table->unsignedInteger('consecutive_failures')->default(0);
            $table->timestamp('last_checked_at')->nullable();
            $table->unsignedSmallInteger('last_status_code')->nullable();
            $table->unsignedInteger('last_response_time_ms')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamp('first_failed_at')->nullable();
            $table->timestamp('down_since')->nullable();
            $table->timestamp('status_changed_at')->nullable();

            // SSL certificate
            $table->timestamp('ssl_expires_at')->nullable();
            $table->string('ssl_issuer')->nullable();
            $table->timestamp('ssl_checked_at')->nullable();
            $table->string('ssl_error', 500)->nullable();
            $table->timestamp('ssl_warning_sent_for')->nullable();

            // Account management
            $table->string('seo_status', 20)->default('not_reviewed')->index();
            $table->string('contact_name')->nullable();
            $table->string('contact_email')->nullable();
            $table->string('contact_phone', 50)->nullable();
            $table->text('notes')->nullable();

            $table->timestamps();
        });

        Schema::create('site_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->constrained()->cascadeOnDelete();
            $table->boolean('is_up');
            $table->unsignedSmallInteger('status_code')->nullable();
            $table->unsignedInteger('response_time_ms')->nullable();
            $table->string('error', 1000)->nullable();
            $table->timestamp('checked_at')->index();

            $table->index(['site_id', 'checked_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_checks');
        Schema::dropIfExists('sites');
    }
};
