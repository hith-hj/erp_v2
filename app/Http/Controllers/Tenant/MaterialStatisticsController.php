<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\MaterialStatisticsRequest;
use App\Services\Materials\MaterialStatistics;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class MaterialStatisticsController extends Controller
{
    public function __invoke(MaterialStatisticsRequest $request, MaterialStatistics $service): View
    {
        return view('tenant.materials.statistics', $service->index($request->user('tenant'), $request->validated()));
    }

    public function export(MaterialStatisticsRequest $request, MaterialStatistics $service): StreamedResponse
    {
        return $service->export($request->user('tenant'), $request->validated());
    }
}
