<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['currencies', 'units', 'account_types', 'partner_types', 'partners', 'partner_details'] as $name) {
            Schema::create($name, function (Blueprint $table) use ($name): void {
                $table->ulid('id')->primary();
                if ($name !== 'partner_details') {
                    if ($name === 'partners') {
                        $table->string('name')->index();
                    } else {
                        $table->string('name')->unique();
                    }
                }
                if (in_array($name, ['currencies', 'units', 'partner_types', 'partners'], true)) {
                    // Reserve codes even after archival so historical references remain unambiguous.
                    $table->string('code', 32)->unique();
                }
                if ($name === 'currencies') {
                    // SQLite NUMERIC affinity uses binary floats. Store validated
                    // fixed-point text on both drivers to preserve all eight decimals.
                    $table->string('rate_to_default', 21);
                    // NULL for non-defaults; UNIQUE permits only one slot numbered 1.
                    $table->unsignedTinyInteger('default_slot')->nullable()->unique();
                }
                if ($name === 'partners') {
                    $table->boolean('is_active')->default(true)->index();
                }
                if ($name === 'partner_details') {
                    $table->foreignUlid('partner_id')->unique()->constrained('partners')->restrictOnDelete();
                    $table->string('first_name')->nullable();
                    $table->string('last_name')->nullable();
                    $table->string('email')->nullable();
                    $table->string('phone', 50)->nullable();
                    $table->text('address')->nullable();
                    $table->string('tax_number', 100)->nullable();
                    $table->text('notes')->nullable();
                }
                $table->ulid('created_by_user_id')->nullable()->index();
                $table->unsignedBigInteger('version')->default(1);
                $table->timestamps();
                $table->softDeletes();
            });
        }

        Schema::create('partner_partner_type', function (Blueprint $table): void {
            // The copy pipeline requires an id on every operational table.
            $table->ulid('id')->primary();
            $table->foreignUlid('partner_id')->constrained('partners')->restrictOnDelete();
            $table->foreignUlid('partner_type_id')->constrained('partner_types')->restrictOnDelete();
            $table->unique(['partner_id', 'partner_type_id']);
        });
    }

    public function down(): void
    {
        foreach (['partner_partner_type', 'partner_details', 'partners', 'partner_types', 'account_types', 'units', 'currencies'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
