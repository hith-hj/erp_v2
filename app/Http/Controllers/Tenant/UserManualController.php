<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class UserManualController extends Controller
{
    public function __invoke(Request $request): View
    {
        $input = $request->validate(['q' => ['nullable', 'string', 'max:100']]);
        $search = mb_trim($input['q'] ?? '');
        $sections = collect(__('manual.sections'))->filter(function (array $section) use ($search): bool {
            return $search === '' || mb_stripos(implode(' ', [$section['title'], $section['intro'], ...$section['steps']]), $search) !== false;
        });

        return view('tenant.user-manual', compact('sections', 'search'));
    }
}
