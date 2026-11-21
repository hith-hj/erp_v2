<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('material_units', function (Blueprint $table): void {
            $table->string('customer_unit_price', 25)->nullable();
            $table->foreignUlid('customer_price_currency_id')->nullable()->constrained('currencies')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('material_units', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('customer_price_currency_id');
            $table->dropColumn('customer_unit_price');
        });
    }
};
