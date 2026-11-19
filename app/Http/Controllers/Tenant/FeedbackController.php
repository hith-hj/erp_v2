<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\StoreFeedbackRequest;
use App\Services\Tenancy\FeedbackService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class FeedbackController extends Controller
{
    public function index(Request $request, FeedbackService $service): View
    {
        return view('tenant.feedback', ['records' => $service->records($request->user('tenant'))]);
    }

    public function store(StoreFeedbackRequest $request, FeedbackService $service): RedirectResponse
    {
        $service->submit($request->user('tenant'), $request->validated());

        return redirect()->route('tenant.feedback.index')->with('status', __('feedback.sent'));
    }
}
