<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Services\Tenancy\RecycleBin;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class RecycleBinController extends Controller
{
    public function index(Request $request, RecycleBin $bin): View
    {
        $input = $request->validate(['resource' => ['sometimes', 'string', 'max:40'], 'q' => ['nullable', 'string', 'max:100']]);
        $resource = $input['resource'] ?? 'materials';
        $records = $bin->records($request->user('tenant'), $resource, $input['q'] ?? '');

        return view('tenant.recycle-bin', ['resources' => $bin->resources(), 'resource' => $resource, 'records' => $records]);
    }

    public function restore(Request $request, RecycleBin $bin, string $resource, string $record): RedirectResponse
    {
        $input = $request->validate(['version' => ['required', 'integer', 'min:1']]);
        $bin->restore($request->user('tenant'), $resource, $record, (int) $input['version']);

        return redirect()->route('tenant.recycle-bin.index', ['resource' => $resource])->with('status', __('recycle.restored'));
    }
}
