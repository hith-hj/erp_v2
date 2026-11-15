<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('manufacturing_recipes', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->string('name');
            $table->foreignUlid('material_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('unit_id')->constrained()->restrictOnDelete();
            $table->string('output_quantity', 25);
            $table->string('request_key', 100)->unique();
            $table->string('fingerprint', 64);
            $this->metadata($table);
        });
        Schema::create('manufacturing_components', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('recipe_id')->constrained('manufacturing_recipes')->restrictOnDelete();
            $table->foreignUlid('material_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('inventory_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('unit_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('currency_id')->constrained()->restrictOnDelete();
            $table->string('quantity', 25);
            $table->string('unit_cost', 25);
            $this->metadata($table);
        });
        Schema::create('production_runs', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('recipe_id')->constrained('manufacturing_recipes')->restrictOnDelete();
            $table->foreignUlid('inventory_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('currency_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('base_currency_id')->constrained('currencies')->restrictOnDelete();
            $table->string('currency_code', 32);
            $table->string('currency_rate', 25);
            $table->string('quantity', 25);
            $table->string('total_cost', 80);
            $table->string('unit_cost', 80);
            $table->string('status', 16)->default('draft')->index();
            $table->string('reference', 100)->nullable();
            $table->text('note')->nullable();
            $table->string('reversal_reason', 500)->nullable();
            $table->string('request_key', 100)->unique();
            $table->string('fingerprint', 64);
            $this->metadata($table);
        });
        Schema::create('production_lines', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('production_run_id')->constrained()->restrictOnDelete();
            $table->string('kind', 16);
            $table->foreignUlid('material_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('inventory_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('unit_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('default_unit_id')->constrained('units')->restrictOnDelete();
            $table->foreignUlid('currency_id')->constrained()->restrictOnDelete();
            $table->string('quantity', 25);
            $table->string('conversion_rate', 25);
            $table->string('normalized_quantity', 50);
            $table->string('unit_cost', 25);
            $table->string('currency_rate', 25);
            $table->string('accepted_rate', 50);
            $table->string('total_cost', 80);
            $table->foreignUlid('stock_movement_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->foreignUlid('reversal_movement_id')->nullable()->unique()->constrained('stock_movements')->restrictOnDelete();
            $this->metadata($table);
        });
    }

    public function down(): void
    {
        foreach (['production_lines', 'production_runs', 'manufacturing_components', 'manufacturing_recipes'] as $table) {
            Schema::dropIfExists($table);
        }
    }

    private function metadata(Blueprint $table): void
    {
        $table->ulid('created_by_user_id')->nullable()->index();
        $table->unsignedBigInteger('version')->default(1);
        $table->timestamps();
        $table->softDeletes();
    }
};
