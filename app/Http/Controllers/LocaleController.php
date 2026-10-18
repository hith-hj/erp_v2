<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class LocaleController
{
    public function __invoke(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'locale' => ['required', Rule::in(['en', 'ar'])],
            'return_to' => ['nullable', 'string', 'regex:~^/(?![/\\\\])[^\\\\\r\n]*$~'],
        ]);
        $request->session()->put('locale', $validated['locale']);

        return redirect()->to($validated['return_to'] ?? '/');
    }
}
