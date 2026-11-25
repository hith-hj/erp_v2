<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trade_documents', fn (Blueprint $table) => $table->string('source', 30)->default('unknown')->index());
        Schema::create('customer_requests', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->string('status', 20)->default('submitted')->index();
            $table->foreignUlid('partner_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('inventory_id')->constrained()->restrictOnDelete();
            $table->string('reference', 100)->nullable();
            $table->text('note')->nullable();
            $table->string('request_key', 100)->unique();
            $table->string('fingerprint', 64);
            $table->foreignUlid('trade_document_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->string('decision_fingerprint', 64)->nullable();
            $table->ulid('reviewed_by_user_id')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('rejection_reason', 500)->nullable();
            $this->metadata($table);
        });
        Schema::create('customer_request_lines', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('customer_request_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('material_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('unit_id')->constrained()->restrictOnDelete();
            $table->string('quantity', 25);
            $this->metadata($table);
        });
        // Move only identifiable, unposted bridge requests. Keep their IDs and notification links.
        DB::table('trade_documents')->where('requires_pricing', true)->where('status', 'draft')->whereNull('deleted_at')
            ->orderBy('id')->chunkById(200, function ($documents): void {
                foreach ($documents as $document) {
                    DB::table('customer_requests')->insert([
                        'id' => $document->id, 'partner_id' => $document->partner_id, 'inventory_id' => $document->inventory_id,
                        'reference' => $document->reference, 'note' => $document->note, 'status' => 'submitted',
                        'request_key' => $document->request_key, 'fingerprint' => $document->fingerprint,
                        'created_by_user_id' => $document->created_by_user_id, 'version' => 1,
                        'created_at' => $document->created_at, 'updated_at' => $document->updated_at,
                    ]);
                    foreach (DB::table('trade_lines')->where('trade_document_id', $document->id)->whereNull('deleted_at')->get() as $line) {
                        DB::table('customer_request_lines')->insert([
                            'id' => $line->id, 'customer_request_id' => $document->id, 'material_id' => $line->material_id,
                            'unit_id' => $line->unit_id, 'quantity' => $line->quantity, 'version' => 1,
                            'created_by_user_id' => $document->created_by_user_id, 'created_at' => $line->created_at, 'updated_at' => $line->updated_at,
                        ]);
                    }
                    DB::table('trade_lines')->where('trade_document_id', $document->id)->update(['deleted_at' => now()]);
                    DB::table('trade_documents')->where('id', $document->id)->update(['deleted_at' => now()]);
                }
            });
    }

    public function down(): void
    {
        // Business requests cannot be safely flattened back into invoices.
        throw new RuntimeException('Restore a database backup to revert the customer request migration.');
    }

    private function metadata(Blueprint $table): void
    {
        $table->ulid('created_by_user_id')->nullable()->index();
        $table->unsignedBigInteger('version')->default(1);
        $table->timestamps();
        $table->softDeletes();
    }
};
