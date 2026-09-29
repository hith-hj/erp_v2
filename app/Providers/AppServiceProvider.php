<?php

declare(strict_types=1);

namespace App\Providers;

use App\Events\OperationalRecordChanged;
use App\Listeners\InvalidateRecordCache;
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
    }
}
