<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_app_accounts', function (Blueprint $table): void {
            $table->foreignUlid('user_id')->constrained()->cascadeOnDelete();
            $table->ulid('database_id');
            $table->ulid('partner_id');
            $table->primary(['user_id', 'database_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_app_accounts');
    }
};
