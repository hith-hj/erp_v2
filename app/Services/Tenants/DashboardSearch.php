<?php

declare(strict_types=1);

namespace App\Services\Tenants;

use App\Enums\ReferenceResource;
use App\Models\Operational\Cashier;
use App\Models\Operational\Inventory;
use App\Models\Operational\Material;
use App\Models\Operational\ProductionRun;
use App\Models\Operational\TradeDocument;
use App\Models\Primary\User;
use App\Services\Tenancy\OperationalAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class DashboardSearch
{
    /** @return list<array{label: string, records: list<array{label: string, id: string, url: string}>, more: bool, url: string}> */
    public function search(User $actor, string $term): array
    {
        $term = mb_trim($term);
        if (mb_strlen($term) < 2 || mb_strlen($term) > 100) {
            throw ValidationException::withMessages(['search' => __('Enter between 2 and 100 characters.')]);
        }

        $resources = [
            ['Materials', Material::class, 'materials', ['name'], 'material'],
            ['Inventories', Inventory::class, 'inventories', ['name'], 'inventory'],
            ['Cashiers', Cashier::class, 'cashiers', ['name'], 'record'],
            ['Purchases and sales', TradeDocument::class, 'documents', ['reference'], 'document'],
            ['Manufacturing', ProductionRun::class, 'manufacturing', ['reference'], 'production'],
        ];
        foreach (ReferenceResource::cases() as $resource) {
            $resources[] = [$resource->label(), $resource->model(), $resource->value, $resource->hasCode() ? ['name', 'code'] : ['name'], 'record'];
        }

        $groups = [];
        $gate = Gate::forUser($actor->fresh());
        foreach ($resources as [$label, $model, $resource, $columns, $parameter]) {
            $ability = $resource.'.view';
            if (! $gate->allows($ability)) {
                continue;
            }
            // Each resource retains its own read capability, even for direct service callers.
            app(OperationalAccess::class)->authorize($actor, $ability);
            $query = $model::query();
            if ($resource === 'documents') {
                app(\App\Services\Finance\TradeDocumentAccess::class)->scope($query, $actor);
            }
            $records = $query->select(array_unique(['id', ...$columns]))
                ->where(function (Builder $query) use ($term, $columns): void {
                    // Escape LIKE metacharacters: a search for % must not list every record.
                    foreach ($columns as $column) {
                        $query->orWhereRaw($query->getGrammar()->wrap($column)." LIKE ? ESCAPE '!'", ['%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term).'%']);
                    }
                    $query->orWhereKey($term);
                })->orderBy($columns[0])->orderBy('id')->limit(11)->get();
            if ($records->isEmpty()) {
                continue;
            }
            $groups[] = [
                'label' => __($label),
                'records' => $records->take(10)->map(fn ($record): array => [
                    'label' => $record->{$columns[0]} ?: Str::limit($record->id, 12),
                    'id' => $record->id,
                    'url' => route('tenant.'.$resource.'.show', [$parameter => $record->id]),
                ])->all(),
                'more' => $records->count() > 10,
                'url' => route('tenant.'.$resource.'.index', ['search' => $term]),
            ];
        }

        return $groups;
    }
}
