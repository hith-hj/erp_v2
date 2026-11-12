<?php

declare(strict_types=1);

namespace App\Http\Controllers\Central;

use App\Http\Controllers\Controller;
use App\Services\Plans\FeatureRegistry;
use Illuminate\Contracts\View\View;

final class FeatureController extends Controller
{
    public function index(): View
    {
        return view('central.features.index', ['features' => FeatureRegistry::definitions()]);
    }
}
