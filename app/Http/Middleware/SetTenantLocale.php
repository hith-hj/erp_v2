<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Primary\TenantSetting;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class SetTenantLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->session()->has('locale')) {
            return $next($request);
        }

        $locale = TenantSetting::query()->where('key', 'default_locale')->value('value');
        if (! in_array($locale, ['en', 'ar'], true)) {
            return $next($request);
        }

        $previous = app()->getLocale();
        app()->setLocale($locale);
        try {
            return $next($request);
        } finally {
            app()->setLocale($previous);
        }
    }
}
