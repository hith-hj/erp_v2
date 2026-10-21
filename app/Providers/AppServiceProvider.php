<?php

declare(strict_types=1);

namespace App\Providers;

use App\Services\Plans\FeatureChecker;
use Illuminate\Support\Facades\Blade;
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
        // Operational record listeners are registered through event discovery.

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
