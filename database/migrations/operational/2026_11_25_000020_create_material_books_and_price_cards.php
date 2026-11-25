<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('material_books', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->string('name')->unique();
            $this->metadata($table);
        });
        Schema::create('material_book_material', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('material_book_id')->constrained('material_books')->restrictOnDelete();
            $table->foreignUlid('material_id')->constrained('materials')->restrictOnDelete();
            $table->unique(['material_book_id', 'material_id']);
        });
        Schema::create('material_price_cards', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('material_id')->constrained('materials')->restrictOnDelete();
            $table->string('name');
            $table->string('price', 25);
            $table->foreignUlid('currency_id')->constrained('currencies')->restrictOnDelete();
            $table->foreignUlid('unit_id')->constrained('units')->restrictOnDelete();
            $table->boolean('is_active')->default(true);
            $this->metadata($table);
            $table->index(['material_id', 'currency_id', 'unit_id']);
        });
        Schema::table('trade_documents', fn (Blueprint $table) => $table->boolean('requires_pricing')->default(false));
        // Preserve old catalogue prices as independent cards, never rewrite invoice snapshots.
        DB::table('material_units')->whereNotNull('customer_unit_price')->whereNotNull('customer_price_currency_id')->orderBy('id')->chunkById(500, function ($rows): void {
            foreach ($rows as $row) {
                DB::table('material_price_cards')->insert(['id' => (string) Str::ulid(), 'material_id' => $row->material_id,
                    'name' => 'Imported price', 'price' => $row->customer_unit_price, 'currency_id' => $row->customer_price_currency_id,
                    'unit_id' => $row->unit_id, 'is_active' => $row->deleted_at === null, 'version' => 1,
                    'created_at' => now(), 'updated_at' => now()]);
            }
        });
        Schema::table('material_units', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('customer_price_currency_id');
            $table->dropColumn('customer_unit_price');
        });
    }

    public function down(): void
    {
        Schema::table('material_units', function (Blueprint $table): void {
            $table->string('customer_unit_price', 25)->nullable();
            $table->foreignUlid('customer_price_currency_id')->nullable()->constrained('currencies')->restrictOnDelete();
        });
        Schema::table('trade_documents', fn (Blueprint $table) => $table->dropColumn('requires_pricing'));
        Schema::dropIfExists('material_price_cards');
        Schema::dropIfExists('material_book_material');
        Schema::dropIfExists('material_books');
    }

    private function metadata(Blueprint $table): void
    {
        $table->ulid('created_by_user_id')->nullable()->index();
        $table->unsignedBigInteger('version')->default(1);
        $table->timestamps();
        $table->softDeletes();
    }
};
