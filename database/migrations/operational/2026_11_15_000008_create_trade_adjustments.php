<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['trade_credit_applications', 'trade_settlement_reversals'] as $name) {
            Schema::create($name, function (Blueprint $table) use ($name): void {
                $table->ulid('id')->primary();
                if ($name === 'trade_credit_applications') {
                    $table->foreignUlid('trade_return_id')->constrained()->restrictOnDelete();
                    $table->foreignUlid('trade_bill_id')->constrained()->restrictOnDelete();
                    $table->string('amount', 50);
                } else {
                    $table->foreignUlid('trade_settlement_id')->unique()->constrained()->restrictOnDelete();
                    $table->foreignUlid('cash_posting_id')->unique()->constrained()->restrictOnDelete();
                }
                $table->string('reason', 500);
                $table->string('request_key', 90)->unique();
                $table->string('fingerprint', 64);
                $table->ulid('created_by_user_id')->nullable()->index();
                $table->unsignedBigInteger('version')->default(1);
                $table->timestamps();
                $table->softDeletes();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('trade_settlement_reversals');
        Schema::dropIfExists('trade_credit_applications');
    }
};
