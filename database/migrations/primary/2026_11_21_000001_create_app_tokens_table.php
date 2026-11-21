<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('app_tokens', function (Blueprint $table): void {
            $table->char('digest', 64)->primary();
            $table->foreignUlid('user_id')->constrained()->cascadeOnDelete();
            $table->string('app', 16);
            $table->timestamp('expires_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('app_tokens');
    }
};
