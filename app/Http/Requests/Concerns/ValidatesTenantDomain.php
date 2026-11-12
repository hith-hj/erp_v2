<?php

declare(strict_types=1);

namespace App\Http\Requests\Concerns;

use App\Models\Central\TenantDomain;
use Illuminate\Validation\Rule;

trait ValidatesTenantDomain
{
    protected function prepareForValidation(): void
    {
        $domain = $this->input('domain');
        if (! is_string($domain)) {
            return;
        }

        $domain = mb_strtolower(mb_trim($domain));
        $reserved = [central_host(), normalize_host((string) config('tenancy.platform_host'))];
        if ($domain !== '' && ! str_contains($domain, '.') && ! in_array($domain, $reserved, true)) {
            $domain .= '.'.normalize_host((string) config('tenancy.tenant_domain_suffix'));
        }
        $this->merge(['domain' => $domain]);
    }

    protected function domainRules(): array
    {
        $suffix = preg_quote(normalize_host((string) config('tenancy.tenant_domain_suffix')), '/');

        return [
            'domain' => [
                'bail', 'required', 'string', 'max:253',
                'regex:/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.'.$suffix.'$/D',
                Rule::notIn([central_host(), normalize_host((string) config('tenancy.platform_host'))]),
                Rule::unique(TenantDomain::class, 'domain'),
            ],
        ];
    }

    public function authorize(): bool
    {
        return true;
    }
}
