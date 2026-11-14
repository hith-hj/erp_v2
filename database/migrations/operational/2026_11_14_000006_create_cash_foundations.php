<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounts', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('material_id')->constrained('materials')->restrictOnDelete();
            $table->foreignUlid('account_type_id')->constrained('account_types')->restrictOnDelete();
            $table->boolean('is_active')->default(true)->index();
            $table->unique(['material_id', 'account_type_id']);
            $this->metadata($table);
        });
        Schema::create('cashiers', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->string('name')->unique();
            $table->foreignUlid('currency_id')->constrained('currencies')->restrictOnDelete();
            $table->string('balance', 34)->default('0');
            $table->boolean('is_active')->default(true)->index();
            $table->unsignedTinyInteger('default_slot')->nullable()->unique();
            $this->metadata($table);
        });
        Schema::create('cash_postings', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('cashier_id')->constrained('cashiers')->restrictOnDelete();
            $table->foreignUlid('destination_id')->nullable()->constrained('cashiers')->restrictOnDelete();
            $table->foreignUlid('currency_id')->constrained('currencies')->restrictOnDelete();
            $table->string('currency_code', 32);
            $table->string('kind', 20);
            $table->string('amount', 25);
            $table->string('reason', 500);
            $table->string('request_key', 100)->unique();
            $table->string('fingerprint', 64);
            $table->ulid('reverses_id')->nullable()->unique();
            $table->index(['cashier_id', 'created_at']);
            $table->index(['destination_id', 'created_at']);
            $this->metadata($table);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_postings');
        Schema::dropIfExists('cashiers');
        Schema::dropIfExists('accounts');
    }

    private function metadata(Blueprint $table): void
    {
        $table->ulid('created_by_user_id')->nullable()->index();
        $table->unsignedBigInteger('version')->default(1);
        $table->timestamps();
        $table->softDeletes();
    }
};
