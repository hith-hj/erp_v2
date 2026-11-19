<?php

declare(strict_types=1);

namespace App\Http\Controllers\Central;

use App\Http\Controllers\Controller;
use App\Models\Central\Feedback;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

final class FeedbackController extends Controller
{
    public function index(Request $request): View
    {
        $input = $request->validate(['status' => ['nullable', Rule::in(Feedback::STATUSES)]]);
        $records = Feedback::query()->with('tenant')
            ->when($input['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->latest()->orderByDesc('id')->paginate(20)->withQueryString();

        return view('central.feedback', compact('records'));
    }

    public function update(Request $request, Feedback $feedback): RedirectResponse
    {
        $input = $request->validate(['status' => ['required', Rule::in(Feedback::STATUSES)]]);
        $feedback->update(['status' => $input['status']]);

        return back()->with('status', __('feedback.updated'));
    }
}
