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
     * Central schema — Spec §5: tenants registry.
     */
    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('name');
            $table->string('operational_database_driver')->default('sqlite');
            $table->string('status')->default('provisioning');
            $table->timestamps();

            // There is deliberately NO `plan` column here.
            //
            // A tenant's plan lives on its `tenant_subscriptions` row, which also
            // carries the term and the per-tenant overrides. A denormalised
            // `plan` FK here used to mirror that pointer, but it had two costs
            // that outweighed the saved join:
            //
            //  - the column name shadowed the `plan()` relation, so `$tenant->plan`
            //    silently returned a raw ULID string while `$tenant->plan()`
            //    returned a model — a trap for every future caller;
            //  - it could drift from the subscription it claimed to mirror.
            //
            // The subscription is now the single source of truth, and the extra
            // query it costs is already being paid by the limit checks anyway.
            $table->index('status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tenants');
    }
};
