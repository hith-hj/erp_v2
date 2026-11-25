<?php

declare(strict_types=1);

use App\Enums\AppChannel;
use App\Http\Controllers\Tenant\Api\AppSessionController;
use App\Http\Controllers\Tenant\Api\AppTradeDocumentController;
use App\Http\Middleware\AuthenticateTenantApp;
use Illuminate\Support\Facades\Route;

foreach (AppChannel::cases() as $app) {
    Route::prefix('api/v1/'.$app->value)->name('apps.'.$app->value.'.')
        ->middleware(['clear-tenancy-context', 'tenant-host', 'tenant-identify', 'tenant-primary-database', 'feature:'.$app->feature()])
        ->group(function () use ($app): void {
            Route::post('/session', [AppSessionController::class, 'store'])
                ->defaults('app', $app->value)->middleware('throttle:10,1')->name('session.store');

            Route::middleware([AuthenticateTenantApp::class.':'.$app->value, 'throttle:120,1'])->group(function () use ($app): void {
                Route::delete('/session', [AppSessionController::class, 'destroy'])->name('session.destroy');
                Route::middleware(['require-operational-database', 'open-operational-database'])->group(function () use ($app): void {
                    Route::get('/notifications', [App\Http\Controllers\Tenant\NotificationController::class, 'index'])->defaults('app', $app->value)->name('notifications.index');
                    Route::patch('/notifications/read-all', [App\Http\Controllers\Tenant\NotificationController::class, 'read'])->defaults('app', $app->value)->name('notifications.read-all');
                    Route::patch('/notifications/{notification}/read', [App\Http\Controllers\Tenant\NotificationController::class, 'read'])->whereUlid('notification')->defaults('app', $app->value)->name('notifications.read');
                    if ($app !== AppChannel::CUSTOMERS) {
                        Route::get('/documents', [AppTradeDocumentController::class, 'index'])->defaults('app', $app->value)->name('documents.index');
                        Route::get('/documents/{document}', [AppTradeDocumentController::class, 'show'])->defaults('app', $app->value)->name('documents.show');
                    }
                    if ($app !== AppChannel::SALES) {
                        Route::get('/requests', [App\Http\Controllers\Tenant\CustomerRequestController::class, 'index'])->defaults('app', $app->value)->name('requests.index');
                        Route::get('/requests/{order}', [App\Http\Controllers\Tenant\CustomerRequestController::class, 'show'])->whereUlid('order')->defaults('app', $app->value)->name('requests.show');
                        if ($app === AppChannel::CUSTOMERS) {
                            Route::post('/requests', [App\Http\Controllers\Tenant\CustomerRequestController::class, 'store'])->defaults('app', $app->value)->name('requests.store');
                        } else {
                            Route::post('/requests/{order}/review', [App\Http\Controllers\Tenant\CustomerRequestController::class, 'review'])->whereUlid('order')->defaults('app', $app->value)->name('requests.review');
                        }
                    }
                    if ($app === AppChannel::SALES) {
                        Route::post('/documents', [AppTradeDocumentController::class, 'store'])->defaults('app', $app->value)->name('documents.store');
                        Route::get('/catalogue', App\Http\Controllers\Tenant\Api\SalesCatalogueController::class)->name('catalogue');
                    } elseif ($app === AppChannel::CUSTOMERS) {
                        Route::get('/catalogue', App\Http\Controllers\Tenant\Api\CustomerCatalogueController::class)->name('catalogue');
                    } else {
                        Route::get('/catalogue/{resource}/{record?}', [App\Http\Controllers\Tenant\Api\AdminCatalogueController::class, 'show'])
                            ->name('catalogue.show');
                        Route::get('/reports/material-statistics', [App\Http\Controllers\Tenant\Api\AdminReportController::class, 'materialStatistics'])
                            ->name('reports.material-statistics');
                        Route::get('/reports/accounting', [App\Http\Controllers\Tenant\Api\AdminReportController::class, 'accounting'])
                            ->name('reports.accounting');
                        Route::get('/reports/cash-ledger', [App\Http\Controllers\Tenant\Api\AdminReportController::class, 'ledger'])
                            ->name('reports.cash-ledger');
                        Route::get('/materials/{material}/distribution', [App\Http\Controllers\Tenant\Api\AdminReportController::class, 'materialDistribution'])
                            ->name('materials.distribution');
                    }
                });
            });
        });
}
