<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Primary\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

final class EnsureTenantUserActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::guard('tenant')->user();

        // Re-read even if the guard retained an already resolved user instance.
        if ($user instanceof User && ! User::query()->whereKey($user->id)->where('is_active', true)->exists()) {
            Auth::guard('tenant')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('tenant.login')->with('error', __('Your account is no longer active.'));
        }

        return $next($request);
    }
}
