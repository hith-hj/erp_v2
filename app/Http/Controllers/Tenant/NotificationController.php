<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Http\Requests\Tenant\NotificationRequest;
use App\Services\Notifications\NotificationInbox;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

final class NotificationController
{
    public function index(NotificationRequest $request, NotificationInbox $inbox): View|JsonResponse
    {
        $data = $inbox->index($request->user('tenant'), $request->validated('filter') === 'unread', $this->audience($request));
        if ($request->expectsJson() || $request->route('app') !== null) {
            return response()->json($data)->header('Cache-Control', 'private, no-store');
        }

        return view('tenant.notifications.index', $data);
    }

    public function read(NotificationRequest $request, NotificationInbox $inbox, ?string $notification = null): RedirectResponse|JsonResponse
    {
        $inbox->read($request->user('tenant'), $notification, $this->audience($request));
        if ($request->expectsJson() || $request->route('app') !== null) {
            return response()->json(['unreadCount' => $inbox->count($request->user('tenant'), $this->audience($request))])->header('Cache-Control', 'private, no-store');
        }

        return redirect()->route('tenant.notifications.index', $request->validated())
            ->with('status', $notification === null ? __('All notifications marked as read.') : __('Notification marked as read.'));
    }

    public function unreadCount(NotificationRequest $request, NotificationInbox $inbox): JsonResponse
    {
        return response()->json(['unreadCount' => $inbox->count($request->user('tenant'))])
            ->header('Cache-Control', 'private, no-store');
    }

    private function audience(NotificationRequest $request): ?string
    {
        $app = $request->route('app');

        return $app === null ? null : ($app === \App\Enums\AppChannel::CUSTOMERS->value ? 'customer' : 'staff');
    }
}
