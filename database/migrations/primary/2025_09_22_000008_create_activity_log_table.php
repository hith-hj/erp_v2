<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Append-only audit trail, in the tenant's own **primary** database.
 *
 * Deliberately NOT in an operational database: a tenant may own several, any
 * of which can be detached or deleted, and audit history must outlive every
 * one of them.
 *
 * `updated_at` and `deleted_at` are intentionally absent — see
 * {@see App\Models\Primary\ActivityLog}, which refuses mutation at the model
 * layer so history cannot be rewritten. A future retention job will prune these
 * rows explicitly.
 *
 * All references are logical (no foreign keys), per Spec §1:
 * `actionable_id` + `actionable_type` identify the changed row on whichever
 * connection it lives, `operational_database_ulid` points at
 * `central.tenant_databases.id`, and `actor_id` points at `primary.users.id`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_log', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('action_type');
            $table->string('actionable_type');
            $table->string('actionable_id');
            $table->ulid('operational_database_ulid')->nullable();
            $table->ulid('actor_id')->nullable();
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->timestamp('created_at');

            // "show the history of this record"
            $table->index(
                ['actionable_type', 'actionable_id'],
                'activity_log_actionable_index',
            );

            // "what happened on this operational database, in order"
            $table->index(
                ['operational_database_ulid', 'created_at'],
                'activity_log_operational_time_index',
            );

            // "who did what"
            $table->index('actor_id', 'activity_log_actor_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_log');
    }
};
