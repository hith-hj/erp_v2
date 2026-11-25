<?php

declare(strict_types=1);

namespace App\Http\Requests\Tenant;

use App\Services\Accounting\BalanceReports;
use Illuminate\Foundation\Http\FormRequest;

final class BalanceReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('tenant') !== null;
    }

    public function rules(): array
    {
        return BalanceReports::rules();
    }
}
