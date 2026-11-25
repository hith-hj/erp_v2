<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('capitals', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->unsignedTinyInteger('slot')->default(1)->unique();
            $table->string('name');
            $this->metadata($table);
        });
        Schema::create('accounting_entries', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->string('kind', 24)->index();
            $table->foreignUlid('expense_id')->nullable()->constrained('expenses')->restrictOnDelete();
            $table->foreignUlid('material_id')->nullable()->constrained('materials')->restrictOnDelete();
            $table->foreignUlid('capital_id')->nullable()->constrained('capitals')->restrictOnDelete();
            $table->string('contributor_name')->nullable();
            $table->string('capital_batch_key', 60)->nullable()->index();
            $table->string('capital_batch_fingerprint', 64)->nullable();
            $table->foreignUlid('currency_id')->constrained('currencies')->restrictOnDelete();
            $table->string('currency_code', 32);
            $table->foreignUlid('rate_base_id')->constrained('currencies')->restrictOnDelete();
            $table->string('currency_rate', 25);
            $table->string('amount', 25);
            $table->foreignUlid('cash_posting_id')->nullable()->unique()->constrained('cash_postings')->restrictOnDelete();
            // Logical self-reference, like cash postings; the copy catalogue rejects self cycles.
            $table->ulid('reverses_id')->nullable()->unique();
            $table->string('reason', 500);
            $table->string('request_key', 80)->unique();
            $table->string('fingerprint', 64);
            $this->metadata($table);
            $table->index(['expense_id', 'created_at']);
            $table->index(['material_id', 'created_at']);
            $table->index(['capital_id', 'created_at']);
            $table->index(['currency_id', 'created_at']);
        });
        Schema::create('budget_reports', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->date('cutoff')->index();
            $table->foreignUlid('currency_id')->constrained('currencies')->restrictOnDelete();
            $table->json('inputs');
            $table->json('report');
            $table->string('request_key', 80)->unique();
            $table->string('fingerprint', 64);
            $this->metadata($table);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('budget_reports');
        Schema::dropIfExists('accounting_entries');
        Schema::dropIfExists('capitals');
    }

    private function metadata(Blueprint $table): void
    {
        $table->ulid('created_by_user_id')->nullable()->index();
        $table->unsignedBigInteger('version')->default(1);
        $table->timestamps();
        $table->softDeletes();
    }
};
