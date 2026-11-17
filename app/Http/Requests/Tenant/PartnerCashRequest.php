<?php

declare(strict_types=1);

namespace App\Http\Requests\Tenant;

use App\Services\Accounting\AccountingRules;
use App\Services\Partners\PartnerFinanceRules;
use Illuminate\Foundation\Http\FormRequest;

final class PartnerCashRequest extends FormRequest
{
    public function authorize(): bool
    {
        $ability = $this->routeIs('tenant.partner-cash.reverse') ? 'reverse' : match ($this->input('kind', 'receipt')) {
            'receipt' => 'receive', 'payment' => 'pay', default => 'invalid',
        };

        return tenant_can('partners.view') && tenant_can('partner-finance.'.$ability);
    }

    public function rules(): array
    {
        if ($this->isMethod('GET')) {
            return ['kind' => ['nullable', 'in:receipt,payment'], 'partner_id' => ['nullable', 'ulid'],
                'cashier_id' => ['nullable', 'ulid'], 'search' => ['nullable', 'string', 'max:255']];
        }

        return $this->routeIs('tenant.partner-cash.reverse') ? AccountingRules::reversal() : PartnerFinanceRules::entry();
    }
}
