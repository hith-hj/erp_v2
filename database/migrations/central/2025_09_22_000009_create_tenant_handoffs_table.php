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
     * Central-to-tenant handoff tokens (Phase 14 / Step 14.1 / Spec §17).
     *
     * Only the SHA-256 *hash* of a token is stored, so a leaked registry row
     * can never be replayed as a handoff URL. `consumed_at` makes every
     * handoff single-use, `expires_at` makes it short-lived, and
     * `central_user_id` records who initiated it for the audit trail.
     */
    public function up(): void
    {
        Schema::connection('central')->create('tenant_handoffs', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('central_user_id')->nullable()->constrained('central_users')->nullOnDelete();
            $table->string('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('consumed_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::connection('central')->dropIfExists('tenant_handoffs');
    }
};
