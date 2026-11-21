<?php

declare(strict_types=1);

namespace App\Http\Controllers\Central;

use App\Enums\AppChannel;
use App\Services\Tenancy\AppSetup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final class AppSetupController
{
    public function __invoke(Request $request, AppSetup $setup): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'url' => ['required', 'string', 'max:2048'],
            'app' => ['required', Rule::enum(AppChannel::class)],
        ]);
        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422)->header('Cache-Control', 'no-store');
        }

        $data = $validator->validated();
        $verified = $setup->verify($data['url'], AppChannel::from($data['app']));

        return response()->json($verified ?? ['message' => 'App setup could not be verified.'], $verified === null ? 404 : 200)
            ->header('Cache-Control', 'no-store');
    }
}
