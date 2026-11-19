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
     * Central schema — Spec §5: per-tenant primary & operational DB registry.
     * The `password` column holds an encrypted value (see TenantDatabase model
     * accessors/mutators). Connection details are never read from .env;
     * they are always resolved dynamically from this table at runtime.
     */
    public function up(): void
    {
        Schema::create('tenant_databases', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('name');
            $table->string('type')->default('operational');
            $table->string('driver')->default('sqlite');
            $table->string('host')->nullable();
            $table->string('port', 10)->nullable();
            $table->string('database')->nullable();
            $table->string('username')->nullable();
            $table->text('password')->nullable();
            $table->text('connection_options')->nullable();
            $table->string('path')->nullable();
            // 'provisioning','active','suspended','failed','deleting',
            $table->string('status')->default('provisioning');
            $table->boolean('is_default')->default(false);
            $table->unsignedBigInteger('size_bytes')->default(0);
            $table->timestamps();

            $table->index(['tenant_id', 'type', 'status']);
            $table->unique(['tenant_id', 'name']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tenant_databases');
    }
};
