<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trade_documents', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->string('kind', 16)->index();
            $table->string('status', 16)->default('draft')->index();
            $table->foreignUlid('partner_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('inventory_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('currency_id')->constrained()->restrictOnDelete();
            $table->string('currency_code', 32);
            $table->foreignUlid('rate_base_id')->nullable()->constrained('currencies')->restrictOnDelete();
            $table->string('currency_rate', 25);
            $table->string('reference', 100)->nullable();
            $table->text('note')->nullable();
            $table->smallInteger('mark')->default(0);
            $table->smallInteger('level')->default(0);
            $table->string('recorded_discount', 12)->nullable();
            $table->string('total', 50)->default('0.00000000');
            $table->string('request_key', 100)->unique();
            $table->string('fingerprint', 64);
            $table->boolean('requires_pricing')->default(false);
            $this->metadata($table);
        });
        Schema::create('trade_lines', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('trade_document_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('material_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('unit_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('default_unit_id')->constrained('units')->restrictOnDelete();
            $table->string('quantity', 25);
            $table->string('conversion_rate', 25);
            $table->string('normalized_quantity', 50);
            $table->string('unit_price', 25);
            $table->string('total', 50);
            $table->foreignUlid('stock_movement_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $this->metadata($table);
        });
        Schema::create('trade_bills', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('trade_document_id')->unique()->constrained()->restrictOnDelete();
            $table->string('amount', 50);
            $table->string('outstanding', 50);
            $this->metadata($table);
        });
        Schema::create('trade_returns', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('trade_document_id')->constrained()->restrictOnDelete();
            $table->string('mode', 16);
            $table->string('amount', 50);
            $table->string('credit_amount', 50)->default('0.00000000');
            $table->string('reason', 500);
            $table->string('request_key', 100)->unique();
            $table->string('fingerprint', 64);
            $this->metadata($table);
        });
        Schema::create('trade_return_lines', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('trade_return_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('trade_line_id')->constrained()->restrictOnDelete();
            $table->string('quantity', 25);
            $table->string('amount', 50);
            $table->foreignUlid('stock_movement_id')->unique()->constrained()->restrictOnDelete();
            $table->unique(['trade_return_id', 'trade_line_id']);
            $this->metadata($table);
        });
        Schema::create('trade_settlements', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('trade_bill_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('trade_return_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignUlid('cash_posting_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignUlid('base_currency_id')->constrained('currencies')->restrictOnDelete();
            $table->foreignUlid('cashier_currency_id')->constrained('currencies')->restrictOnDelete();
            $table->foreignUlid('bill_currency_id')->constrained('currencies')->restrictOnDelete();
            $table->string('cashier_rate', 25);
            $table->string('bill_rate', 25);
            $table->string('accepted_rate', 25);
            $table->boolean('overridden');
            $table->string('cashier_amount', 25);
            $table->string('bill_amount', 50);
            $table->string('kind', 16);
            $table->string('request_key', 100)->unique();
            $table->string('fingerprint', 64);
            $this->metadata($table);
        });
    }

    public function down(): void
    {
        foreach (['trade_settlements', 'trade_return_lines', 'trade_returns', 'trade_bills', 'trade_lines', 'trade_documents'] as $table) {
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
