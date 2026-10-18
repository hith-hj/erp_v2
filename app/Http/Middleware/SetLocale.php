<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $previous = app()->getLocale();
        $locale = $request->session()->get('locale', $previous);
        app()->setLocale(in_array($locale, ['en', 'ar'], true) ? $locale : 'en');

        try {
            return $next($request);
        } finally {
            app()->setLocale($previous);
        }
    }
}
