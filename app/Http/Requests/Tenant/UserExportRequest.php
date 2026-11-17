<?php

declare(strict_types=1);

namespace App\Http\Requests\Tenant;

use App\Services\Reporting\UserCatalogueExport;
use Illuminate\Foundation\Http\FormRequest;

final class UserExportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return tenant_can('manage-users') && tenant_can('users.export');
    }

    public function rules(): array
    {
        return UserCatalogueExport::rules();
    }
}
