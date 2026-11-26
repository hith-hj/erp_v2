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
     * Operational schema — Spec §7 / Step 6.2. This migration is *shared*
     * between SQLite and MySQL operational databases: it only uses portable
     * Blueprint column types (ulid, string, text, timestamps) so the exact
     * same file runs against both drivers.
     *
     * `created_by_user_id` references `primary.users.id` logically only — no
     * physical foreign key is possible across database connections (Spec §1,
     * "Cross-database relationships").
     */
    public function up(): void
    {
        Schema::create('materials', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('type', 20)->default('base')->index();
            $table->boolean('is_active')->default(true)->index();
            $table->ulid('parent_id')->nullable()->index();
            $table->ulid('created_by_user_id')->nullable();
            $table->timestamps();
            $table->softDeletes()->after('updated_at');
            $table->unsignedInteger('version')->default(0)->after('deleted_at');

            $table->index('created_by_user_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('materials');
    }
};
