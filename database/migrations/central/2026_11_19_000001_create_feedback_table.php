<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('central')->create('feedback', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->ulid('reporter_id');
            $table->string('reporter_name');
            $table->string('reporter_email');
            $table->string('kind', 20);
            $table->string('subject', 160);
            $table->text('description');
            $table->string('status', 20)->default('open');
            $table->timestamps();
            $table->index(['tenant_id', 'reporter_id', 'created_at']);
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::connection('central')->dropIfExists('feedback');
    }
};
