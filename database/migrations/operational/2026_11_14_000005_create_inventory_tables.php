<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventories', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->string('name')->unique();
            $table->boolean('is_active')->default(true)->index();
            $table->unsignedTinyInteger('default_slot')->nullable()->unique();
            $table->ulid('created_by_user_id')->nullable()->index();
            $table->unsignedBigInteger('version')->default(1);
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('stock_balances', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('inventory_id')->constrained('inventories')->restrictOnDelete();
            $table->foreignUlid('material_id')->constrained('materials')->restrictOnDelete();
            $table->string('quantity', 42)->default('0');
            $table->unique(['inventory_id', 'material_id']);
            $table->ulid('created_by_user_id')->nullable()->index();
            $table->unsignedBigInteger('version')->default(1);
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('stock_movements', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('inventory_id')->constrained('inventories')->restrictOnDelete();
            $table->foreignUlid('destination_id')->nullable()->constrained('inventories')->restrictOnDelete();
            $table->foreignUlid('material_id')->constrained('materials')->restrictOnDelete();
            $table->foreignUlid('unit_id')->constrained('units')->restrictOnDelete();
            $table->foreignUlid('default_unit_id')->constrained('units')->restrictOnDelete();
            $table->string('kind', 20);
            $table->string('entered_quantity', 21);
            $table->string('conversion_rate', 21);
            $table->string('quantity', 42);
            $table->string('reason', 500);
            $table->string('request_key', 100)->unique();
            $table->string('fingerprint', 64);
            // Logical same-table reference avoids insert-order coupling during snapshots.
            $table->ulid('reverses_id')->nullable()->unique();
            $table->index(['inventory_id', 'created_at']);
            $table->index(['destination_id', 'created_at']);
            $table->index(['material_id', 'created_at']);
            $table->ulid('created_by_user_id')->nullable()->index();
            $table->unsignedBigInteger('version')->default(1);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('stock_balances');
        Schema::dropIfExists('inventories');
    }
};
