<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('privacy_requests', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('type', 32); // access|correction|deletion|restriction|portability
            $table->string('state', 24)->default('open'); // open|reviewing|fulfilled|rejected|closed
            $table->text('description')->nullable();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->text('resolution')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'state']);
        });

        Schema::create('coverage_policies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('region_id')->constrained('regions')->cascadeOnDelete();
            $table->string('service_code', 64);
            $table->unsignedInteger('minimum_verified_providers')->default(1);
            $table->boolean('is_active')->default(false);
            $table->string('activation_state', 24)->default('pending_simulation');
            $table->json('simulator_result')->nullable();
            $table->timestamps();
            $table->unique(['region_id', 'service_code']);
        });

        Schema::create('notification_dispatches', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('kind', 64);
            $table->string('channel', 24); // push|sms|whatsapp|email|in_app
            $table->string('state', 24)->default('queued'); // queued|sent|delivered|failed|acknowledged
            $table->string('locale', 8)->default('ar');
            $table->json('payload')->nullable();
            $table->string('provider_reference')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'kind', 'state']);
        });

        Schema::create('payout_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payout_batch_id')->constrained('payout_batches')->cascadeOnDelete();
            $table->foreignId('professional_profile_id')->constrained('professional_profiles')->restrictOnDelete();
            $table->decimal('gross', 18, 2)->default(0);
            $table->decimal('commission', 18, 2)->default(0);
            $table->decimal('adjustments', 18, 2)->default(0);
            $table->decimal('net', 18, 2)->default(0);
            $table->string('state', 16)->default('pending');
            $table->timestamps();
            $table->unique(['payout_batch_id', 'professional_profile_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payout_items');
        Schema::dropIfExists('notification_dispatches');
        Schema::dropIfExists('coverage_policies');
        Schema::dropIfExists('privacy_requests');
    }
};