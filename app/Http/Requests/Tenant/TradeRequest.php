<?php

declare(strict_types=1);

namespace App\Http\Requests\Tenant;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class TradeRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (in_array($this->route('tradeAbility'), ['create', 'update'], true) && is_array($this->input('lines'))) {
            // Spare table rows are harmless; partially entered rows must still be validated.
            $this->merge(['lines' => array_values(array_filter($this->input('lines'), fn ($line) => ! is_array($line)
                || collect($line)->only(['material_id', 'unit_id', 'quantity', 'unit_price', 'price_card_id'])->contains(fn ($value) => $value !== '' && $value !== null)))]);
        }

        if ($this->route('tradeAbility') === 'return' && is_array($this->input('lines'))) {
            // Keep submitted indexes so quantity errors stay attached to the right material row.
            $this->merge(['lines' => array_filter($this->input('lines'), fn ($line) => ! is_array($line) || (($line['quantity'] ?? '') !== '' && ($line['quantity'] ?? null) !== null))]);
        }
    }

    public function authorize(): bool
    {
        return Gate::forUser($this->user('tenant'))->allows('documents.'.$this->route('tradeAbility'));
    }

    public function rules(): array
    {
        return [
            'kind' => ['nullable', Rule::in(['purchase', 'sale'])],
            'source' => ['nullable', Rule::in(['system', 'sales-app', 'customer-request', 'unknown'])],
            'search' => ['nullable', 'string', 'max:100'], 'page' => ['nullable', 'integer', 'min:1'],
            ...($this->routeIs('tenant.documents.index', 'tenant.documents.export') ? [
                'status' => ['nullable', Rule::in(['draft', 'saved', 'checked', 'audited'])],
                'partner' => ['nullable', 'string', 'max:100'],
                'from' => ['nullable', 'date_format:Y-m-d'],
                'to' => ['nullable', 'date_format:Y-m-d', ...($this->filled('from') ? ['after_or_equal:from'] : [])],
            ] : []),
            'partner_id' => ['nullable', 'ulid'], 'inventory_id' => ['nullable', 'ulid'], 'currency_id' => ['nullable', 'ulid'],
            'reference' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:5000'], 'mark' => ['nullable', 'integer', 'between:-32768,32767'], 'level' => ['nullable', 'integer', 'between:-32768,32767'],
            'recorded_discount' => ['nullable', 'string', 'regex:/^(?:100|[0-9]{1,2})(?:\.[0-9]{1,8})?$/D'], 'version' => ['nullable', 'integer', 'min:1'],
            'request_key' => ['nullable', 'string', 'max:100'], 'reason' => ['nullable', 'string', 'max:500'],
            'cashier_id' => ['nullable', 'ulid'], 'amount' => ['nullable', 'string', 'max:25'], 'rate' => ['nullable', 'string', 'max:25'],
            'mode' => ['nullable', Rule::in(['credit', 'refund'])], 'return_id' => ['nullable', 'ulid'], 'settlement_id' => ['nullable', 'ulid'],
            'lines' => ['nullable', 'array', 'max:100'], 'lines.*.material_id' => ['nullable', 'ulid'],
            'lines.*.price_card_id' => ['nullable', 'ulid'], 'lines.*.unit_id' => ['nullable', 'ulid'], 'lines.*.line_id' => ['nullable', 'ulid'],
            'lines.*.quantity' => ['nullable', 'string', 'max:25'], 'lines.*.unit_price' => ['nullable', 'string', 'max:25'],
            'refund' => ['nullable', 'array'], 'refund.cashier_id' => ['nullable', 'ulid'],
            'refund.amount' => ['nullable', 'string', 'max:25'], 'refund.rate' => ['nullable', 'string', 'max:25'],
        ];
    }
}
