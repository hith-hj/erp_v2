<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant\Api;

use App\Enums\AppChannel;
use App\Models\Primary\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Timebox;

final class AppSessionController
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'string', 'email', 'max:255'], 'password' => ['required', 'string', 'max:255']]);
        $app = AppChannel::from($request->route('app'));
        $actor = app(Timebox::class)->call(function (Timebox $timebox) use ($data): ?User {
            $user = User::query()->where('email', $data['email'])->where('is_active', true)->first();

            if ($user !== null && Hash::check($data['password'], $user->password)) {
                $timebox->returnEarly();

                return $user;
            }

            return null;
        }, 200000);
        abort_unless($actor instanceof User, 401, 'Invalid credentials.');
        abort_unless($app->allowsActor($actor), 403);

        $token = bin2hex(random_bytes(32));
        $expires = now()->addHours(12);
        DB::connection('primary')->table('app_tokens')->insert([
            'digest' => hash('sha256', $token), 'user_id' => $actor->id,
            'app' => $app->value, 'expires_at' => $expires,
        ]);

        return response()->json(['token_type' => 'Bearer', 'access_token' => $token, 'expires_at' => $expires->toISOString()], 201)
            ->header('Cache-Control', 'no-store');
    }

    public function destroy(Request $request): Response
    {
        DB::connection('primary')->table('app_tokens')->where('digest', $request->attributes->get('app.token_digest'))->delete();

        return response()->noContent();
    }
}
