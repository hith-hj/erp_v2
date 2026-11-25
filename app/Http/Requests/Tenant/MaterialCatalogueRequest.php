<?php

declare(strict_types=1);

namespace App\Http\Requests\Tenant;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

final class MaterialCatalogueRequest extends FormRequest
{
    public function authorize(): bool
    {
        $gate = Gate::forUser($this->user('tenant'));
        if ($this->routeIs('tenant.materials.books.update')) {
            return $gate->allows('materials.update') && $gate->allows('material-books.view');
        }

        return $gate->allows('materials.view') && $gate->allows('material-prices.'.($this->isMethod('GET') ? 'view' : ($this->isMethod('DELETE') ? 'delete' : ($this->route('card') ? 'update' : 'create'))));
    }

    public function rules(): array
    {
        if ($this->isMethod('GET')) {
            return ['edit' => ['nullable', 'ulid']];
        }
        if ($this->routeIs('tenant.materials.books.update')) {
            return ['book_ids' => ['sometimes', 'array', 'max:100'], 'book_ids.*' => ['required', 'ulid', 'distinct'], 'version' => ['required', 'integer', 'min:1']];
        }

        return $this->isMethod('DELETE') ? ['version' => ['required', 'integer', 'min:1']]
            : \App\Actions\Materials\SaveMaterialPriceCard::rules($this->route('card') !== null);
    }
}
