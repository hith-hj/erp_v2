<?php

declare(strict_types=1);

namespace App\Http\Requests\Tenant;

use App\Services\Inventory\InventoryRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

final class StockRequest extends FormRequest
{
    public function authorize(): bool
    {
        $kind = $this->route('movement') === null ? $this->input('kind') : 'reverse';

        return in_array($kind, ['receipt', 'withdrawal', 'transfer', 'reverse'], true)
            && Gate::forUser($this->user('tenant'))->allows('stock.'.$kind);
    }

    public function rules(): array
    {
        return $this->route('movement') === null ? InventoryRules::movement() : [
            'reason' => ['required', 'string', 'max:500'],
            'request_key' => InventoryRules::movement()['request_key'],
        ];
    }
}
