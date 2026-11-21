<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\AppChannel;
use App\Models\Primary\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

final class AuthenticateTenantApp
{
    public function handle(Request $request, Closure $next, string $channel): Response
    {
        $app = AppChannel::from($channel);
        $token = $request->bearerToken();
        abort_unless(is_string($token) && preg_match('/^[a-f0-9]{64}$/D', $token) === 1, 401);

        $digest = hash('sha256', $token);
        $owner = DB::connection('primary')->table('app_tokens')->where('digest', $digest)
            ->where('app', $channel)->where('expires_at', '>', now())->value('user_id');
        $actor = $owner === null ? null : User::query()->where('is_active', true)->find($owner);
        abort_unless($actor instanceof User, 401);
        abort_unless($app->allowsActor($actor), 403);

        $request->setUserResolver(fn ($guard = null) => $guard === null || $guard === 'tenant' ? $actor : null);
        $request->attributes->set('app.token_digest', $digest);

        return $next($request);
    }
}
