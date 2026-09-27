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
     * Session store for tenant users (Step 8.2). Deliberately a different table
     * from `central_sessions`.
     *
     * The table lives on the central registry connection: the session store is
     * created by the framework's session middleware *before* any tenancy route
     * middleware runs, i.e. before the dynamic `primary` connection of the
     * resolved tenant is configured. Pointing it at an unconfigured dynamic
     * connection would make every tenant request fail. The connection is
     * configurable (SESSION_CONNECTION_TENANT) so a deployment with an
     * always-available dedicated session connection can relocate it.
     *
     * `user_id` is a logical reference to the tenant's primary `users.id` — no
     * physical foreign key is possible across databases.
     */
    public function up(): void
    {
        Schema::create('tenant_sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->ulid('tenant_id')->nullable()->index();
            $table->ulid('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();

            // The revocation path filters on the tenant alone; the audit path
            // filters on tenant + user.
            $table->index(['tenant_id', 'user_id'], 'tenant_sessions_tenant_user_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tenant_sessions');
    }
};
