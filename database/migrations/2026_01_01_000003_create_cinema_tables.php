<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'stripe_customer_id')) {
                $table->string('stripe_customer_id')->nullable()->unique();
            }
            if (! Schema::hasColumn('users', 'is_staff')) {
                $table->boolean('is_staff')->default(false);
            }
        });
        if (! Schema::hasTable('subscriptions')) Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('stripe_subscription_id')->unique();
            $table->string('plan_slug');
            $table->string('status')->default('incomplete');
            $table->timestamp('current_period_start')->nullable();
            $table->timestamp('current_period_end')->nullable();
            $table->boolean('cancel_at_period_end')->default(false);
            $table->timestamps();
        });
        if (! Schema::hasTable('ticket_wallets')) Schema::create('ticket_wallets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedInteger('available_credits')->default(0);
            $table->unsignedInteger('used_credits')->default(0);
            $table->unsignedInteger('rollover_credits')->default(0);
            $table->timestamp('cycle_start')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });
        if (! Schema::hasTable('movies')) Schema::create('movies', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('original_title')->nullable();
            $table->text('synopsis');
            $table->string('genre');
            $table->unsignedSmallInteger('duration');
            $table->string('rating');
            $table->decimal('score', 3, 1);
            $table->string('poster');
            $table->string('backdrop')->nullable();
            $table->string('tag')->nullable();
            $table->timestamps();
        });
        if (! Schema::hasTable('rooms')) Schema::create('rooms', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->json('layout');
            $table->timestamps();
        });
        Schema::create('sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('movie_id')->constrained()->cascadeOnDelete();
            $table->foreignId('room_id')->constrained()->cascadeOnDelete();
            $table->timestamp('starts_at')->index();
            $table->string('format');
            $table->string('language')->default('Legendado');
            $table->unsignedInteger('price')->default(4000);
            $table->timestamps();
        });
        Schema::create('orders', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained();
            $table->foreignId('session_id')->constrained('sessions');
            $table->string('status')->default('pending');
            $table->unsignedInteger('amount');
            $table->boolean('credit_applied')->default(true);
            $table->string('plan_slug');
            $table->timestamp('credit_cycle_start')->nullable();
            $table->string('stripe_payment_intent_id')->nullable()->unique();
            $table->string('stripe_checkout_id')->nullable();
            $table->timestamp('expires_at');
            $table->timestamps();
        });
        Schema::create('session_seats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('session_id')->constrained('sessions')->cascadeOnDelete();
            $table->string('label');
            $table->string('type')->default('standard');
            $table->string('status')->default('available');
            $table->foreignId('reserved_by')->nullable()->constrained('users');
            $table->timestamp('reserved_until')->nullable()->index();
            $table->foreignUuid('order_id')->nullable()->constrained('orders');
            $table->unique(['session_id', 'label']);
            $table->timestamps();
        });
        Schema::create('tickets', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained();
            $table->foreignId('session_seat_id')->unique()->constrained();
            $table->foreignUuid('order_id')->constrained();
            $table->string('qr_code_hash', 64)->unique();
            $table->text('qr_payload');
            $table->boolean('subscription_credit')->default(false);
            $table->timestamp('checked_in_at')->nullable();
            $table->timestamps();
        });
        Schema::create('benefit_coupons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained();
            $table->string('kind')->default('combo');
            $table->timestamp('cycle_start');
            $table->timestamp('expires_at');
            $table->timestamp('redeemed_at')->nullable();
            $table->string('code')->unique();
            $table->unique(['user_id', 'kind', 'cycle_start']);
            $table->timestamps();
        });
        Schema::create('stripe_events', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('type');
            $table->json('payload');
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['stripe_events', 'benefit_coupons', 'tickets', 'session_seats', 'orders', 'sessions', 'rooms', 'movies', 'ticket_wallets', 'subscriptions'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['stripe_customer_id', 'is_staff']);
        });
    }
};
