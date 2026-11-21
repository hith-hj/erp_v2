<?php

declare(strict_types=1);

namespace App\Services\Tenancy;

use App\Enums\AppChannel;
use App\Models\Central\Tenant;
use App\Models\Central\TenantDomain;
use App\Services\Plans\FeatureChecker;

final class AppSetup
{
    public function __construct(private FeatureChecker $features) {}

    public function links(Tenant $tenant): array
    {
        $domain = $tenant->domains()->primary()->value('domain');
        if ($domain === null || ! $tenant->canAuthenticate()) {
            return [];
        }

        $links = [];
        foreach (AppChannel::cases() as $app) {
            if ($this->features->allows($tenant, $app->feature())) {
                $links[] = ['label' => $app->label(), 'url' => $this->url($domain, $app)];
            }
        }

        return $links;
    }

    public function verify(string $scannedUrl, AppChannel $app): ?array
    {
        $parts = parse_url($scannedUrl);
        if ($parts === false || ($parts['scheme'] ?? null) !== 'https' || ! isset($parts['host'])) {
            return null;
        }

        $registration = TenantDomain::query()->primary()->with('tenant')->where('domain', $parts['host'])->first();
        $tenant = $registration?->tenant;
        if ($tenant === null || ! $tenant->canAuthenticate()) {
            return null;
        }

        $canonicalUrl = $this->url($registration->domain, $app);
        if ($scannedUrl !== $canonicalUrl || ! $this->features->allows($tenant, $app->feature())) {
            return null;
        }

        return ['tenant' => $tenant->name, 'app' => $app->value, 'api_base_url' => $canonicalUrl];
    }

    private function url(string $domain, AppChannel $app): string
    {
        return 'https://'.$domain.'/api/v1/'.$app->value;
    }
}
