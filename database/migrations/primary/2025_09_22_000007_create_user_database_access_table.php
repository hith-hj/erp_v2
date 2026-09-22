<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_database_access', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('user_id');
            $table->ulid('tenant_database_id');
            $table->timestamps();

            // No cross-database FK — logical reference only.
            // tenant_database_id references central.tenant_databases.id
            // but we cannot create a physical FK across connections.
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_database_access');
    }
};
