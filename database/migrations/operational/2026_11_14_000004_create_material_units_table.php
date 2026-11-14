<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('material_units', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('material_id')->constrained('materials')->restrictOnDelete();
            $table->foreignUlid('unit_id')->constrained('units')->restrictOnDelete();
            $table->foreignUlid('default_unit_id')->constrained('units')->restrictOnDelete();
            $table->string('rate_to_default', 21);
            $table->unsignedTinyInteger('default_slot')->nullable();
            $table->unique(['material_id', 'unit_id']);
            $table->unique(['material_id', 'default_slot']);
            $table->ulid('created_by_user_id')->nullable()->index();
            $table->unsignedBigInteger('version')->default(1);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('material_units');
    }
};
