<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant\Api;

use App\Services\Accounting\AccountingService;
use App\Services\Materials\MaterialInventory;
use App\Services\Materials\MaterialReader;
use App\Services\Materials\MaterialStatistics;
use App\Services\Tenancy\OperationalAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class AdminReportController
{
    public function accounting(Request $request, AccountingService $accounting): JsonResponse
    {
        $data = $accounting->index($request->user('tenant'), $request->query());
        $data['entries']->through(fn ($entry) => $entry->only([
            'id', 'kind', 'expense_id', 'material_id', 'capital_id', 'contributor_name', 'currency_id',
            'currency_code', 'currency_rate', 'amount', 'cash_posting_id', 'reverses_id', 'reason', 'created_at',
        ]));

        return $this->json([
            'entries' => $data['entries'], 'summary' => $data['summary'],
            'capital_balances' => $data['capitalBalances'],
        ]);
    }

    public function ledger(Request $request, AccountingService $accounting): JsonResponse
    {
        $data = $accounting->ledger($request->user('tenant'), $request->query());
        $data['entries']->through(fn ($entry) => $entry->only([
            'id', 'cashier_id', 'destination_id', 'currency_id', 'currency_code',
            'kind', 'amount', 'ledger_delta', 'created_at',
        ]));

        return $this->json(array_intersect_key($data, array_flip(['entries', 'opening', 'closing', 'from', 'to', 'currencies'])));
    }

    public function materialStatistics(Request $request, MaterialStatistics $report): JsonResponse
    {
        $data = $report->index($request->user('tenant'), $request->query());

        return $this->json([
            'material' => $data['material']?->only(['id', 'name']),
            'entries' => $data['entries'],
            'summary' => $data['summary'],
        ]);
    }

    public function materialDistribution(Request $request, string $material, MaterialReader $reader, MaterialInventory $inventory): JsonResponse
    {
        $actor = $request->user('tenant');
        app(OperationalAccess::class)->authorize($actor, 'materials.view');
        $record = $reader->findOrFail($material);

        return $this->json($inventory->distribution($actor, $record) + [
            'unit' => $record->defaultUnitMapping?->defaultUnit?->code,
        ]);
    }

    private function json(array $data): JsonResponse
    {
        return response()->json($data)->header('Cache-Control', 'private, no-store');
    }
}
