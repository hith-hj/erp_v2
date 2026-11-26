<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('personal_notes', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->string('name', 150)->default('Personal note');
            $table->text('description');
            $table->date('reminder_date');
            $table->string('status', 20)->default('active');
            $table->unsignedBigInteger('reminder_revision')->default(1);
            $table->unsignedBigInteger('recorded_revision')->default(0);
            $table->ulid('created_by_user_id')->index();
            $table->unsignedBigInteger('version')->default(1);
            $table->timestamps();
            $table->softDeletes();
            $table->index(['status', 'reminder_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('personal_notes');
    }
};
