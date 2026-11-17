<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\CatalogueExportRequest;
use App\Services\Reporting\CatalogueExport;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class CatalogueExportController extends Controller
{
    public function __invoke(CatalogueExportRequest $request, CatalogueExport $service): StreamedResponse
    {
        return $service->download($request->user('tenant'), (string) $request->route('exportResource'), $request->validated());
    }

    public function balances(CatalogueExportRequest $request, string $inventory, CatalogueExport $service): StreamedResponse
    {
        return $service->balances($request->user('tenant'), $inventory, $request->validated());
    }
}
