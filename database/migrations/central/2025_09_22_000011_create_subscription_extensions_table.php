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
     * Something added on top of a live subscription without rebinding the
     * tenant to a different plan: extra time, an extra feature, or a
     * one-off adjustment to a single limit.
     *
     * Extensions are the reason a tenant no longer has to leave a plan just
     * to get one more month or one more feature.
     */
    public function up(): void
    {
        Schema::create('subscription_extensions', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('subscription_id')
                ->constrained('tenant_subscriptions')
                ->cascadeOnDelete();

            $table->string('kind');

            // Which target a `feature` / `limit` extension acts on.
            $table->string('feature_key')->nullable();
            $table->string('limit_key')->nullable();
            $table->integer('limit_delta')->nullable();

            // For a `time` extension.
            $table->unsignedInteger('extra_days')->default(0);

            $table->timestamp('starts_at');
            // NULL = the grant does not expire on its own.
            $table->timestamp('ends_at')->nullable();

            $table->string('reason')->nullable();
            $table->foreignUlid('created_by')->nullable();

            $table->timestamps();

            $table->index(['subscription_id', 'kind']);
            $table->index(['subscription_id', 'ends_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('subscription_extensions');
    }
};
