<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('provider')->default('stripe');
            $table->string('provider_ref');
            $table->string('provider_payment_id')->nullable();
            $table->decimal('amount');
            $table->string('currency', 3)->default('usd');
            $table->string('status')->default('pending');
            $table->text('payment_url')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->unique(['provider', 'provider_ref']);
        });

        DB::statement(
            'CREATE UNIQUE INDEX payments_provider_payment_id_unique
            ON payments (provider, provider_payment_id) WHERE provider_payment_id
            IS NOT NULL'
        );

        Schema::create('refunds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->constrained()->restrictOnDelete();
            $table->string('provider')->default('stripe');
            $table->string('provider_refund_id')->nullable();
            $table->string('idempotency_key')->unique();
            $table->decimal('amount');
            $table->string('status')->default('pending');
            $table->string('reason');
            $table->timestamp('refunded_at')->nullable();
            $table->timestamps();

            $table->unique(['provider', 'provider_refund_id']);
            $table->index('payment_id');
        });

        Schema::create('refund_tickets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('refund_id')->constrained()->restrictOnDelete();
            $table->foreignId('ticket_id')->constrained()->restrictOnDelete();
            $table->decimal('amount');
            $table->timestamps();
        });

        Schema::create('payment_webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('provider');
            $table->string('external_id');
            $table->string('type');
            $table->jsonb('payload');
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->unique(['provider', 'external_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payments');
        Schema::dropIfExists('refunds');
        Schema::dropIfExists('refund_tickets');
        Schema::dropIfExists('payment_webhook_events');
    }
};
