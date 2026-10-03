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
     * Central schema — Spec §5: subscription plans.
     */
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table) {
            $table->ulid('id')->primary();

            // A plan is a *template*, not a tenant's plan. `name` is a display
            // label and is deliberately NOT unique: two templates may share it
            // (an `Enterprise` and a forked `Enterprise` for one tenant), which
            // is what makes the catalogue forkable. `slug` is the stable,
            // unique handle the rest of the system refers to.
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();

            // Template inheritance: a regional or tiered variant restates only
            // what it changes and inherits the rest.
            $table->ulid('parent_id')->nullable();

            // The extensibility targets. Limits and features live here rather
            // than in columns so adding one never requires a migration.
            $table->json('limits_json')->default('{}');
            $table->json('features_json')->default('{}');

            // Optimistic locking: two admins editing the same template is
            // exactly how a limit change gets lost.
            $table->unsignedInteger('version')->default(0);

            // A retired template keeps its subscriptions and history; it just
            // stops appearing in the picker.
            $table->boolean('is_active')->default(true);
            $table->boolean('is_system_default')->default(false);
            $table->timestamps();

            // The three limits `PlanLimitGuard` still reads from columns. They
            // are superseded by `limits_json` and are dropped once the guard is
            // switched over to the resolver — kept here because that guard is
            // the current authority and must not change behaviour.
            $table->unsignedInteger('max_operational_databases')->default(0);
            $table->unsignedInteger('max_database_size_mb')->default(0);
            $table->unsignedInteger('max_total_database_size_mb')->default(0);

            $table->foreign('parent_id')
                ->references('id')
                ->on('plans')
                ->nullOnDelete();

            $table->index('parent_id');
            $table->index('is_active');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('plans');
    }
};
