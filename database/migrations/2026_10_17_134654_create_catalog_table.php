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
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('name')->index();
            $table->string('slug')->unique()->index();
            $table->string('icon')->nullable();
            $table->timestamps();
        });

        Schema::create('events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title')->index();
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->string('venue_name');
            $table->string('city')->index();
            $table->string('address')->nullable();
            $table->timestamp('starts_at');
            $table->timestamp('sales_start_at')->nullable();
            $table->timestamp('sales_end_at')->nullable();
            $table->string('status')->default('draft');
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'starts_at']);
        });

        Schema::create('ticket_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->restrictOnDelete();
            $table->string('name')->index();
            $table->decimal('price');
            $table->integer('quota');
            $table->integer('reserved')->default(0);
            $table->integer('sold')->default(0);
            $table->integer('max_per_order')->default(4);
            $table->string('status')->default('active');
            $table->timestamps();
        });

        DB::statement(
            'ALTER TABLE ticket_types
            ADD CONSTRAINT ticket_types_stock_check
            CHECK (
                reserved >= 0
                AND sold >= 0
                AND quota >= 0
                AND reserved + sold <= quota
            )'
        );

        DB::statement(
            'CREATE EXTENSION
            IF NOT EXISTS pg_trgm'
        );

        DB::statement(
            'CREATE INDEX events_title_trgm
            ON events USING gin (title gin_trgm_ops)'
        );
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('categories');
        Schema::dropIfExists('events');
        Schema::dropIfExists('ticket_types');
    }
};
