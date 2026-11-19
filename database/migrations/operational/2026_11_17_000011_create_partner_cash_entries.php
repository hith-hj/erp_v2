<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('partner_cash_entries', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('partner_id')->constrained()->restrictOnDelete();
            $table->string('role', 16);
            $table->string('kind', 16);
            $table->foreignUlid('currency_id')->constrained()->restrictOnDelete();
            $table->string('currency_code', 32);
            $table->string('amount', 50);
            $table->foreignUlid('base_currency_id')->constrained('currencies')->restrictOnDelete();
            $table->string('currency_rate', 25);
            $table->string('cashier_rate', 25);
            $table->string('accepted_rate', 25);
            $table->boolean('overridden');
            $table->foreignUlid('cash_posting_id')->unique()->constrained()->restrictOnDelete();
            $table->ulid('reverses_id')->nullable()->unique();
            $table->string('reason', 500);
            $table->string('request_key', 80)->unique();
            $table->string('fingerprint', 64);
            $table->ulid('created_by_user_id')->nullable()->index();
            $table->unsignedBigInteger('version')->default(1);
            $table->timestamps();
            $table->softDeletes();
            $table->index(['partner_id', 'role', 'currency_id', 'created_at'], 'partner_cash_position_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('partner_cash_entries');
    }
};
