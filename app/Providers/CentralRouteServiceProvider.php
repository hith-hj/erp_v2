<?php

declare(strict_types=1);

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

final class CentralRouteServiceProvider extends ServiceProvider
{
    /**
     * The path to the central routes file.
     */
    protected string $centralRouteFile = __DIR__.'/../../routes/central.php';

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Phase 9.6+: Load central routes with auth:central middleware group.
        // Currently routes are loaded via routes/web.php requires.
    }
}
