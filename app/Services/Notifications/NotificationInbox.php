<?php

declare(strict_types=1);

namespace App\Services\Notifications;

use App\Models\Primary\User;
use App\Services\Tenancy\OperationalAccess;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class NotificationInbox
{
    public function index(User $actor, bool $unread = false, ?string $audience = null): array
    {
        $query = $this->visible($actor, $audience);
        $items = $query->when($unread, fn ($q) => $q->whereNull('n.read_at'))->orderByDesc('n.created_at')->orderByDesc('n.id')
            ->paginate(25, ['n.id', 'n.read_at', 'n.created_at', 'e.kind', 'e.subject_id'])->withQueryString();
        $canOpenRecord = $audience === null && Gate::forUser($actor->fresh())->allows('customer-orders.review');
        $items->through(function ($item) use ($canOpenRecord, $audience): array {
            $url = null;
            if ($audience === 'customer') {
                $url = route('apps.customers.requests.show', $item->subject_id, false);
            } elseif ($canOpenRecord) {
                $url = route('tenant.customer-orders.show', $item->subject_id, false);
            }

            return ['id' => $item->id, 'kind' => $item->kind, 'subject_id' => $item->subject_id,
                'title' => $item->kind === 'customer-request.received' ? __('New customer request') : __('Your customer request was accepted'),
                'read_at' => $item->read_at, 'created_at' => $item->created_at, 'url' => $url];
        });

        return ['notifications' => $items, 'unreadCount' => $this->count($actor, $audience)];
    }

    public function count(User $actor, ?string $audience = null): int
    {
        return $this->visible($actor, $audience)->whereNull('n.read_at')->count();
    }

    public function read(User $actor, ?string $id, ?string $audience = null): void
    {
        if ($id !== null) {
            $item = $this->visible($actor, $audience)->where('n.id', $id)->first(['n.id']);
            abort_if($item === null, 404);
            $this->mark($actor, [$item->id]);

            return;
        }
        $this->visible($actor, $audience)->whereNull('n.read_at')->select('n.id')->lazyById(200, 'n.id', 'id')
            ->chunk(200)->each(fn ($rows) => $this->mark($actor, $rows->pluck('id')->all()));
    }

    private function mark(User $actor, array $ids): void
    {
        app(\App\Actions\Notifications\MarkInboxRead::class)->handle($actor, $ids);
    }

    private function visible(User $actor, ?string $audience): Builder
    {
        app(OperationalAccess::class)->authorize($actor, 'notifications.view');
        $review = Gate::forUser($actor->fresh())->allows('customer-orders.review');
        $customer = app(\App\Services\Tenancy\CustomerAppAccess::class)->partnerId($actor, operationalDatabase()->id);

        return DB::connection('operational')->table('inbox_notifications as n')
            ->join('notification_events as e', 'e.id', '=', 'n.event_id')
            ->join('customer_requests as d', 'd.id', '=', 'e.subject_id')->whereNull('d.deleted_at')
            ->where('n.recipient_user_id', $actor->id)
            ->when($audience !== null, fn ($q) => $q->where('n.audience', $audience))
            ->where(function ($q) use ($review, $customer, $actor): void {
                if ($review) {
                    $q->where('n.audience', 'staff');
                }
                if ($customer !== null) {
                    $method = $review ? 'orWhere' : 'where';
                    $q->$method(fn ($q) => $q->where('n.audience', 'customer')->where('d.partner_id', $customer)->where('d.created_by_user_id', $actor->id));
                }
                if (! $review && $customer === null) {
                    $q->whereRaw('1 = 0');
                }
            });
    }
}
