<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Services\Accounting\LedgerEntries;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class LedgerEntriesController extends Controller
{
    public function store(Request $request, LedgerEntries $entries): RedirectResponse
    {
        $entries->post($request->user('tenant'), $request->all());

        return redirect()->route('tenant.ledgers.index', ['section' => 'view'])->with('status', __('Accounting operation completed.'));
    }
}
