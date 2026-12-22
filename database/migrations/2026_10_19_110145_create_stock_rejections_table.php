<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('stock_rejections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_type_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('requested_quantity');
            $table->unsignedInteger('available_at_request');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['ticket_type_id', 'user_id']);
        });

        Schema::table('order_items', fn (Blueprint $table) => $table->index('ticket_type_id'));
        Schema::table('events', fn (Blueprint $table) => $table->index('created_by'));
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('events', fn (Blueprint $table) => $table->dropIndex('created_by'));
        Schema::table('order_items', fn (Blueprint $table) => $table->dropIndex('ticket_type_id'));
        Schema::dropIfExists('stock_rejections');
    }
};
