<?php

declare(strict_types=1);

namespace App\Http\Requests\Tenant;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

final class InventoryOperationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::forUser($this->user('tenant'))->allows('inventories.'.$this->route('inventoryOperation'));
    }

    public function rules(): array
    {
        return $this->route('inventoryOperation') === 'assign'
            ? ['material_id' => [$this->isMethod('DELETE') ? 'sometimes' : 'required', 'ulid']]
            : ['version' => ['required', 'integer', 'min:1']];
    }
}
