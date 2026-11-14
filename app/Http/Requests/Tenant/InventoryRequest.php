<?php

declare(strict_types=1);

namespace App\Http\Requests\Tenant;

use App\Services\Inventory\InventoryRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

final class InventoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::forUser($this->user('tenant'))->allows('inventories.'.($this->isMethod('POST') ? 'create' : 'update'));
    }

    public function rules(): array
    {
        return InventoryRules::record($this->route('inventory'));
    }
}
