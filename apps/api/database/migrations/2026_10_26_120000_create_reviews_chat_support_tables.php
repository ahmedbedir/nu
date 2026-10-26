<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ratings, visit chat and support tickets (decisions #53–#57, #213, #221).
 *
 * Reviews are published only after moderation, and never expose patient data.
 * Chat is bound to a legitimate booking and is not a general messaging service.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('booking_id')->constrained('bookings')->cascadeOnDelete();
            $table->foreignId('visit_id')->nullable()->constrained('visits')->nullOnDelete();
            $table->foreignId('author_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('professional_profile_id')->nullable()->constrained('professional_profiles')->nullOnDelete();
            $table->string('direction', 32)->default('customer_to_provider'); // customer_to_provider|provider_to_customer
            $table->unsignedTinyInteger('cleanliness')->nullable();
            $table->unsignedTinyInteger('punctuality')->nullable();
            $table->unsignedTinyInteger('professionalism')->nullable();
            $table->unsignedTinyInteger('communication')->nullable();
            $table->unsignedTinyInteger('overall');
            $table->text('comment')->nullable();
            $table->string('moderation_status', 24)->default('pending'); // pending|approved|rejected
            $table->foreignId('moderated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('moderated_at')->nullable();
            $table->timestamps();

            $table->unique(['booking_id', 'author_user_id'], 'hc_review_unique');
            $table->index(['professional_profile_id', 'moderation_status']);
        });

        Schema::create('chat_conversations', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('booking_id')->constrained('bookings')->cascadeOnDelete();
            $table->string('scope', 24)->default('visit'); // visit|support
            $table->string('status', 16)->default('open'); // open|closed
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->unique(['booking_id', 'scope']);
        });

        Schema::create('chat_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained('chat_conversations')->cascadeOnDelete();
            $table->foreignId('sender_user_id')->constrained('users')->restrictOnDelete();
            $table->string('sender_role', 16); // customer|professional|staff
            $table->text('body');
            $table->boolean('contains_phi')->default(false);
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->index(['conversation_id', 'created_at']);
        });

        Schema::create('support_ticket_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('support_ticket_id')->constrained('support_tickets')->cascadeOnDelete();
            $table->string('event', 48);
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('payload')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_ticket_events');
        Schema::dropIfExists('chat_messages');
        Schema::dropIfExists('chat_conversations');
        Schema::dropIfExists('reviews');
    }
};