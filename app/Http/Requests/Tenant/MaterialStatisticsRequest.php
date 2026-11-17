<?php

declare(strict_types=1);

namespace App\Http\Requests\Tenant;

use App\Services\Materials\MaterialStatistics;
use Illuminate\Foundation\Http\FormRequest;

final class MaterialStatisticsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('tenant')->hasPermission($this->routeIs('tenant.material-statistics.export') ? 'material-reports.export' : 'material-reports.view');
    }

    public function rules(): array
    {
        return MaterialStatistics::rules();
    }
}
