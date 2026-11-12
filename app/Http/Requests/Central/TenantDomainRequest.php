<?php

declare(strict_types=1);

namespace App\Http\Requests\Central;

use App\Http\Requests\Concerns\ValidatesTenantDomain;
use Illuminate\Foundation\Http\FormRequest;

final class TenantDomainRequest extends FormRequest
{
    use ValidatesTenantDomain;

    public function rules(): array
    {
        return $this->domainRules();
    }
}
