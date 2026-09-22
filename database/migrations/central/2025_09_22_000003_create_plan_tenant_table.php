<?php

declare(strict_types=1);

use App\Models\Central\Plan;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Central schema — Spec §28: plan↔tenant assignment history with
     * start_at / end_at to detect plan expiry and the need to repurchase.
     */
    public function up(): void
    {
        Schema::create('plan_tenant', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignIdFor(Plan::class)->constrained()->cascadeOnDelete();
            $table->foreignUlid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->timestamp('start_at');
            $table->timestamp('end_at')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->unique(['plan_id', 'tenant_id', 'start_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('plan_tenant');
    }
};
