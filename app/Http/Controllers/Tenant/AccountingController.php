<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\AccountingRequest;
use App\Services\Accounting\AccountingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class AccountingController extends Controller
{
    public function balances(\App\Http\Requests\Tenant\BalanceReportRequest $request, \App\Services\Accounting\BalanceReports $reports): View|StreamedResponse
    {
        $export = $request->routeIs('tenant.balance-reports.export');
        $data = $reports->build($request->user('tenant'), $request->validated(), $export);
        if ($export) {
            return \App\Support\CsvDownload::make('balances.csv', ['Name', 'Currency', 'Owed to us', 'We owe', 'Balance', 'Cutoff', 'Direct receipts', 'Direct payments'],
                (function () use ($data) {
                    foreach ($data['rows'] as $row) {
                        yield [$row['name'], $row['currency'], $row['owed_to_us'], $row['we_owe'], $row['balance'], $data['cutoff'], $row['direct_received'] ?? '', $row['direct_paid'] ?? ''];
                    }
                })());
        }

        return view('tenant.accounting.balances', $data);
    }

    public function index(AccountingRequest $request, AccountingService $service): View
    {
        return view('tenant.accounting.index', $service->index($request->user('tenant'), $request->validated()));
    }

    public function form(AccountingRequest $request, AccountingService $service): View
    {
        return view('tenant.accounting.form', $service->form($request->user('tenant'), $request->validated('kind') ?? 'expense-payment', $request->validated()));
    }

    public function ledger(AccountingRequest $request, AccountingService $service): View
    {
        return view('tenant.accounting.ledger', $service->ledger($request->user('tenant'), $request->validated()));
    }

    public function budgets(AccountingRequest $request, AccountingService $service): View
    {
        return view('tenant.accounting.budgets', $service->budgets($request->user('tenant')));
    }

    public function budgetForm(AccountingRequest $request, AccountingService $service): View
    {
        return view('tenant.accounting.budget-form', $service->budgetForm($request->user('tenant')));
    }

    public function budget(AccountingRequest $request, AccountingService $service): View
    {
        return view('tenant.accounting.budget', ['record' => $service->budget($request->user('tenant'), $request->route('report'))]);
    }

    public function export(AccountingRequest $request, AccountingService $service): StreamedResponse
    {
        return $service->export($request->user('tenant'), explode('.', $request->route('accountingAbility'))[0], $request->validated(), $request->route('report'));
    }

    public function mutate(AccountingRequest $request, AccountingService $service): RedirectResponse
    {
        $actor = $request->user('tenant');
        $data = $request->validated();
        $route = 'tenant.accounting.index';
        $parameters = [];
        switch ($request->route('accountingAbility')) {
            case 'capital.batch':
                app(\App\Services\Accounting\CapitalContributions::class)->post($actor, $data);
                $parameters = ['section' => 'capital'];
                break;
            case 'accounting.post': $service->post($actor, $data);
                break;
            case 'accounting.reverse': $service->post($actor, $data, $request->route('entry'));
                break;
            case 'accounting.update-capital': $service->capital($actor, $data);
                break;
            case 'budgets.create':
                $record = $service->saveBudget($actor, $data);
                $route = 'tenant.budgets.show';
                $parameters = [$record->id];
                break;
            case 'budgets.delete':
                $service->deleteBudget($actor, $request->route('report'), (int) $data['version']);
                $route = 'tenant.budgets.index';
                break;
            default: abort(404);
        }

        return redirect()->route($route, $parameters)->with('status', __('Accounting operation completed.'));
    }
}
