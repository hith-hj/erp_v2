<?php

declare(strict_types=1);

namespace App\Http\Requests\Tenant;

use App\Services\Partners\PartnerFinanceRules;
use Illuminate\Foundation\Http\FormRequest;

final class ReferenceShowRequest extends FormRequest
{
    public function authorize(): bool
    {
        return tenant_can($this->route('referenceResource').'.view');
    }

    public function rules(): array
    {
        return $this->route('referenceResource') === 'partners' ? PartnerFinanceRules::filters() : [];
    }
}
