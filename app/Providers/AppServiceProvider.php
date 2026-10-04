<?php

declare(strict_types=1);

namespace App\Providers;

use App\Events\OperationalRecordChanged;
use App\Listeners\InvalidateRecordCache;
use App\Services\Plans\FeatureChecker;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

final class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Tenant business records announce themselves after they persist.
        // Listeners registered here are deliberately *not* transactional:
        // they run after the write, so a slow or failing projection can never
        // block a save. Anything that must not be lost belongs in the audit
        // trait, which is wired into the model lifecycle itself.
        Event::listen(OperationalRecordChanged::class, InvalidateRecordCache::class);

        // Features gate the UI as well as the routes, and both read the same
        // resolved plan: `@feature('reporting.export') … @else … @endfeature`
        // renders only for a tenant entitled to it, so a button and the route
        // behind it can never disagree about what is allowed. Blade also derives
        // `@elsefeature('other.key')` — an *else-if* on another feature key, as
        // it does for `@elsecan` — which is not a plain negative branch.
        Blade::if('feature', static function (string ...$features): bool {
            return app(FeatureChecker::class)->allowsAll(tenant(), ...$features);
        });
    }
}
