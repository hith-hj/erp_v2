<?php

declare(strict_types=1);

namespace App\Http\Requests\Tenant;

use App\Services\Reporting\CatalogueExport;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

final class CatalogueExportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::forUser($this->user('tenant'))->allows($this->route('exportResource').'.export');
    }

    public function rules(): array
    {
        return CatalogueExport::rules();
    }
}
