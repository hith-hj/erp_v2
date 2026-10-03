<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * A tenant's live subscription to a plan template: what it is bound to, for
     * how long, and how it departs from the template.
     *
     * This row — not `tenants.plan` — is the source of truth for what a tenant
     * may do. `tenants.plan` is kept as a denormalised pointer to the plan of
     * the current subscription so the existing `Tenant::plan()` relation, the
     * central dashboard and the plan dropdown keep resolving without a join.
     */
    public function up(): void
    {
        Schema::create('tenant_subscriptions', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignUlid('plan_id')->constrained('plans')->cascadeOnDelete();
            $table->ulid('supersedes_id')->nullable();

            $table->timestamp('starts_at');
            // NULL = perpetual. Never "forever" expressed as a sentinel date.
            $table->timestamp('ends_at')->nullable();
            $table->timestamp('grace_ends_at')->nullable();

            $table->string('status')->default('active');

            // Limit keys present here *replace* the template's value; keys
            // absent from here are inherited.
            $table->json('overrides_json')->default('{}');
            // Feature keys mapped to a bool: an explicit opt-out of a feature
            // the template grants, or an opt-in to one it does not.
            $table->json('feature_overrides_json')->default('{}');

            $table->timestamps();

            $table->foreign('supersedes_id')
                ->references('id')
                ->on('tenant_subscriptions')
                ->nullOnDelete();

            $table->index(['tenant_id', 'status']);
            $table->index(['tenant_id', 'ends_at']);
            $table->index('plan_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tenant_subscriptions');
    }
};
