<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notification_events', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->string('event_key', 100)->unique();
            $table->string('kind', 60);
            $table->ulid('subject_id');
            $table->ulid('actor_user_id');
            $table->timestamp('delivered_at')->nullable()->index();
            $table->unsignedBigInteger('subject_revision')->nullable();
            $table->timestamps();
        });
        Schema::create('inbox_notifications', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('event_id')->constrained('notification_events')->restrictOnDelete();
            // Logical primary-user identity: never a cross-database foreign key.
            $table->ulid('recipient_user_id');
            $table->string('audience', 20);
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->unique(['event_id', 'recipient_user_id']);
            $table->index(['recipient_user_id', 'read_at', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inbox_notifications');
        Schema::dropIfExists('notification_events');
    }
};
