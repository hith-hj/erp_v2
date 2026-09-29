<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Give `materials` the two columns {@see App\Models\Operational\OperationalModel}
 * requires of every operational table.
 *
 * This migration is *shared* between SQLite and MySQL operational databases —
 * portable Blueprint types only, so the same file runs against both drivers.
 *
 * `version` is the optimistic-locking counter: it is incremented on every save
 * and compared by `saveWithVersion()`, so two users editing the same row
 * cannot silently overwrite each other.
 *
 * `deleted_at` makes deletes soft, which is what ERP data needs — entries are
 * reversed and corrected, never destroyed, so history stays reconstructable.
 *
 * Every future operational table must be created with these two columns, since
 * the base model relies on both existing.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('materials', function (Blueprint $table) {
            $table->timestamp('deleted_at')->nullable()->after('updated_at');
            $table->unsignedInteger('version')->default(0)->after('deleted_at');
        });
    }

    public function down(): void
    {
        Schema::table('materials', function (Blueprint $table) {
            $table->dropColumn(['deleted_at', 'version']);
        });
    }
};
