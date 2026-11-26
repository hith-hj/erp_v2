<?php

declare(strict_types=1);

use App\Http\Controllers\Tenant\AuthController;
use App\Http\Controllers\Tenant\DashboardController;
use App\Http\Controllers\Tenant\DatabaseManagementController;
use App\Http\Controllers\Tenant\HandoffController;
use App\Http\Controllers\Tenant\MaterialController;
use App\Http\Controllers\Tenant\OperationalDatabaseController;
use App\Providers\TenantRouteServiceProvider;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Tenant Routes (Spec §13, §24)
|--------------------------------------------------------------------------
|
| Served from tenant subdomains only. Middleware ordering is load-bearing
| (Spec §12):
|
|   tenant-host             reject the central host
|   tenant-identify         host → central tenant_domains → Tenant
|   tenant-primary-database configure `primary` for that tenant
|   auth:tenant             authenticate against the tenant's own primary.users
|
| Tenant users use the `tenant_sessions` table, so a session minted on one
| tenant host is never presented to another.
|
| Operational screens add `require-operational-database` (re-validate the selected data
| source: ownership, type, status, plan, user grant) and
| `open-operational-database` (configure + publish the connection).
|
| A route may additionally gate on a *feature* with `feature:reporting.export`
| (or `feature:a,b` when all of them are required). The gate reads the tenant's
| resolved plan — template, overrides and live extensions — so a capability
| bought as an extension opens the route without the tenant leaving its plan.
| The matching `@feature(...)` Blade directive drives the UI from the same
| answer, so a button and the route behind it can never disagree.
|
*/

Route::middleware(['web', 'clear-tenancy-context', 'tenant-host', 'tenant-identify'])
    ->get('/', [App\Http\Controllers\LandingController::class, 'tenant'])->name('tenant.home');

Route::middleware(TenantRouteServiceProvider::MIDDLEWARE)
    ->name(TenantRouteServiceProvider::NAME_PREFIX)
    ->group(function (): void {
        Route::middleware(['guest:tenant', 'throttle:10,1'])->group(function (): void {
            Route::get('/login', [AuthController::class, 'showLoginForm'])->name('login');
            Route::post('/login', [AuthController::class, 'login'])->name('login.attempt');
        });

        // Phase 14 — central-to-tenant handoff. Deliberately outside the
        // `auth:tenant` group: the handoff *is* the authentication. It still
        // runs behind tenant-host / tenant-identify / tenant-primary-database,
        // so a token can only ever sign you into the host you are on.
        Route::get('/handoff', [HandoffController::class, 'accept'])
            ->middleware('throttle:20,1')
            ->name('handoff');

        Route::middleware('auth:tenant')->group(function (): void {
            // Static help remains reachable before choosing an operational database.
            Route::get('/user-manual', App\Http\Controllers\Tenant\UserManualController::class)->name('user-manual');
            Route::get('/feedback', [App\Http\Controllers\Tenant\FeedbackController::class, 'index'])->name('feedback.index')->can('feedback.view');
            Route::post('/feedback', [App\Http\Controllers\Tenant\FeedbackController::class, 'store'])->name('feedback.store')->can('feedback.create')->middleware('throttle:5,1');
            Route::middleware([
                'require-operational-database', 'open-operational-database',
                'scoped-cache', 'scoped-queue', 'scoped-storage',
            ])->group(function (): void {
                Route::get('/dashboard/search', [DashboardController::class, 'search'])->name('dashboard.search');
                Route::get('/notifications', [App\Http\Controllers\Tenant\NotificationController::class, 'index'])->name('notifications.index')->can('notifications.view');
                Route::controller(App\Http\Controllers\Tenant\PersonalNoteController::class)->prefix('notes')->name('notes.')->can('notes.view')->group(function (): void {
                    Route::get('/', 'index')->name('index');
                    Route::post('/', 'save')->name('store');
                    Route::get('/{note}', 'show')->whereUlid('note')->name('show');
                    Route::put('/{note}', 'save')->whereUlid('note')->name('update');
                });
                Route::get('/notifications/unread-count', [App\Http\Controllers\Tenant\NotificationController::class, 'unreadCount'])->name('notifications.unread-count')->can('notifications.view');
                Route::patch('/notifications/read-all', [App\Http\Controllers\Tenant\NotificationController::class, 'read'])->name('notifications.read-all')->can('notifications.view');
                Route::patch('/notifications/{notification}/read', [App\Http\Controllers\Tenant\NotificationController::class, 'read'])->whereUlid('notification')->name('notifications.read')->can('notifications.view');
                Route::get('/recycle-bin', [App\Http\Controllers\Tenant\RecycleBinController::class, 'index'])
                    ->name('recycle-bin.index')->can('access-archived-data');
                Route::post('/recycle-bin/{resource}/{record}/restore', [App\Http\Controllers\Tenant\RecycleBinController::class, 'restore'])
                    ->whereUlid('record')->name('recycle-bin.restore')->can('access-archived-data');
                foreach (App\Services\Reporting\CatalogueExport::RESOURCES as $exportResource) {
                    Route::get('/'.$exportResource.'/export', App\Http\Controllers\Tenant\CatalogueExportController::class)
                        ->defaults('exportResource', $exportResource)->name($exportResource.'.export')->can($exportResource.'.export');
                }
                Route::get('/material-statistics/export', [App\Http\Controllers\Tenant\MaterialStatisticsController::class, 'export'])
                    ->name('material-statistics.export')->can('material-reports.export');
                Route::get('/material-statistics', App\Http\Controllers\Tenant\MaterialStatisticsController::class)
                    ->name('material-statistics.index')->can('material-reports.view');
                Route::get('/inventories/{inventory}/export', [App\Http\Controllers\Tenant\CatalogueExportController::class, 'balances'])
                    ->defaults('exportResource', 'inventories')->name('inventories.export-balances')->can('inventories.export')->can('inventories.view');
                Route::get('/materials/{material}/units', [App\Http\Controllers\Tenant\MaterialUnitController::class, 'show'])
                    ->name('materials.units')->can('units.view')->can('materials.view');
                Route::controller(App\Http\Controllers\Tenant\MaterialCatalogueController::class)->group(function (): void {
                    Route::get('/materials/{material}/price-cards', 'prices')->name('materials.price-cards')->can('materials.view')->can('material-prices.view');
                    Route::post('/materials/{material}/price-cards', 'savePrice')->name('materials.price-cards.store')->can('materials.view')->can('material-prices.create');
                    Route::put('/materials/{material}/price-cards/{card}', 'savePrice')->name('materials.price-cards.update')->can('materials.view')->can('material-prices.update');
                    Route::delete('/materials/{material}/price-cards/{card}', 'savePrice')->name('materials.price-cards.destroy')->can('materials.view')->can('material-prices.delete');
                    Route::put('/materials/{material}/books', 'books')->name('materials.books.update')->can('materials.update')->can('material-books.view');
                });
                Route::controller(App\Http\Controllers\Tenant\InventoryController::class)->name('inventories.')->group(function (): void {
                    Route::get('/inventories/census', 'census')->name('census')->can('inventories.view');
                    Route::get('/inventories', 'index')->name('index')->can('inventories.browse');
                    Route::get('/inventories/create', 'create')->name('create')->can('inventories.create');
                    Route::post('/inventories', 'store')->name('store')->can('inventories.create');
                    Route::get('/inventories/{inventory}/edit', 'edit')->name('edit')->can('inventories.update');
                    Route::get('/inventories/{inventory}', 'show')->name('show')->can('inventories.browse');
                    Route::put('/inventories/{inventory}', 'update')->name('update')->can('inventories.update');
                    Route::patch('/inventories/{inventory}/set-default', 'change')->defaults('inventoryOperation', 'set-default')->name('set-default')->can('inventories.set-default');
                    Route::delete('/inventories/{inventory}', 'change')->defaults('inventoryOperation', 'delete')->name('destroy')->can('inventories.delete');
                    Route::post('/inventories/{inventory}/materials', 'assign')->defaults('inventoryOperation', 'assign')->name('assign')->can('inventories.assign');
                    Route::delete('/inventories/{inventory}/materials/{material}', 'assign')->defaults('inventoryOperation', 'assign')->name('unassign')->can('inventories.assign');
                });
                Route::controller(App\Http\Controllers\Tenant\StockController::class)->name('stock.')->group(function (): void {
                    Route::get('/stock', 'index')->name('index')->can('stock.view');
                    Route::get('/stock/create', 'create')->name('create')->can('stock.view');
                    // The Form Request and shared action authorize the selected operation.
                    Route::post('/stock', 'store')->name('store')->can('stock.view');
                    Route::post('/stock/{movement}/reverse', 'reverse')->name('reverse')->can('stock.reverse');
                });
                Route::post('/materials/{material}/units', [App\Http\Controllers\Tenant\MaterialUnitController::class, 'store'])
                    ->name('materials.units.store')->can('units.update')->can('materials.update');
                foreach (App\Enums\ReferenceResource::cases() as $resource) {
                    $controller = App\Http\Controllers\Tenant\ReferenceDataController::class;
                    if ($resource !== App\Enums\ReferenceResource::CURRENCIES) {
                        Route::get('/'.$resource->value.'/create-batch', [$controller, 'batch'])
                            ->defaults('referenceResource', $resource->value)
                            ->name($resource->value.'.batch')->can($resource->value.'.create');
                        Route::post('/'.$resource->value.'/create-batch', [$controller, 'batchStore'])
                            ->defaults('referenceResource', $resource->value)
                            ->name($resource->value.'.batch-store')->can($resource->value.'.create');
                    }
                    foreach ([
                        ['get', '', 'index', 'view'],
                        ['get', '/create', 'create', 'create'],
                        ['post', '', 'store', 'create'],
                        ['get', '/{record}/edit', 'edit', 'update'],
                        ['get', '/{record}', 'show', 'view'],
                        ['put', '/{record}', 'update', 'update'],
                        ['delete', '/{record}', 'destroy', 'delete'],
                    ] as [$verb, $path, $method, $ability]) {
                        Route::{$verb}('/'.$resource->value.$path, [$controller, $method])
                            ->defaults('referenceResource', $resource->value)
                            ->name($resource->value.'.'.$method)->can($resource->value.'.'.$ability);
                    }
                }
                foreach ([
                    ['get', '/accounting', 'index', 'accounting.index', 'accounting.view'],
                    ['get', '/accounting/create', 'form', 'accounting.create', 'accounting.view'],
                    ['get', '/accounting/export', 'export', 'accounting.export', 'accounting.export'],
                    ['post', '/accounting', 'mutate', 'accounting.store', 'accounting.post'],
                    ['post', '/accounting/{entry}/reverse', 'mutate', 'accounting.reverse', 'accounting.reverse'],
                    ['put', '/capital', 'mutate', 'accounting.capital', 'accounting.update-capital'],
                    ['post', '/capital/lines', 'mutate', 'accounting.capital-lines', 'capital.batch'],
                    ['get', '/ledgers', 'ledger', 'ledgers.index', 'ledgers.view'],
                    ['get', '/ledgers/export', 'export', 'ledgers.export', 'ledgers.export'],
                    ['get', '/budgets', 'budgets', 'budgets.index', 'budgets.view'],
                    ['get', '/budgets/create', 'budgetForm', 'budgets.create', 'budgets.create'],
                    ['post', '/budgets', 'mutate', 'budgets.store', 'budgets.create'],
                    ['get', '/budgets/{report}/export', 'export', 'budgets.export', 'budgets.export'],
                    ['get', '/budgets/{report}', 'budget', 'budgets.show', 'budgets.view'],
                    ['delete', '/budgets/{report}', 'mutate', 'budgets.destroy', 'budgets.delete'],
                ] as [$verb, $path, $method, $name, $ability]) {
                    Route::{$verb}($path, [App\Http\Controllers\Tenant\AccountingController::class, $method])
                        ->defaults('accountingAbility', $ability)->name($name)->can(in_array($ability, ['accounting.post', 'capital.batch'], true) ? 'accounting.view' : $ability);
                }
                Route::post('/ledgers/entries', [App\Http\Controllers\Tenant\LedgerEntriesController::class, 'store'])->name('ledgers.entries.store')->can('ledgers.view');
                Route::get('/balance-reports', [App\Http\Controllers\Tenant\AccountingController::class, 'balances'])->name('balance-reports.index')->can('balance-reports.view');
                Route::get('/balance-reports/export', [App\Http\Controllers\Tenant\AccountingController::class, 'balances'])->name('balance-reports.export')->can('balance-reports.view');
                Route::controller(App\Http\Controllers\Tenant\CustomerRequestController::class)->prefix('customer-orders')->name('customer-orders.')->can('customer-orders.review')->group(function (): void {
                    Route::get('/', 'index')->name('index');
                    Route::get('/{order}', 'show')->whereUlid('order')->name('show');
                    Route::get('/{order}/availability', 'availability')->whereUlid('order')->name('availability');
                    Route::post('/{order}/review', 'review')->whereUlid('order')->name('review');
                });
                foreach ([
                    ['get', '/documents', 'index', 'index', 'view'],
                    ['get', '/documents/create', 'form', 'create', 'create'],
                    ['get', '/documents/export', 'export', 'export', 'export'],
                    ['post', '/documents', 'mutate', 'store', 'create'],
                    ['get', '/documents/{document}/edit', 'form', 'edit', 'update'],
                    ['put', '/documents/{document}', 'mutate', 'update', 'update'],
                    ['delete', '/documents/{document}', 'mutate', 'destroy', 'delete'],
                    ['get', '/documents/{document}', 'show', 'show', 'view'],
                    ...array_map(fn ($verb) => ['post', '/documents/{document}/'.$verb, 'mutate', $verb, $verb], ['save', 'check', 'audit', 'pay', 'return', 'refund', 'apply-credit', 'correct']),
                ] as [$verb, $path, $method, $name, $ability]) {
                    Route::{$verb}($path, [App\Http\Controllers\Tenant\TradeDocumentController::class, $method])
                        ->defaults('tradeAbility', $ability)->name('documents.'.$name)->can('documents.'.$ability);
                }
                foreach ([
                    ['get', '/manufacturing', 'index', 'index', 'view'],
                    ['get', '/manufacturing/export', 'export', 'export', 'export'],
                    ['get', '/manufacturing/recipes/create', 'form', 'recipes.create', 'create-recipe'],
                    ['post', '/manufacturing/recipes', 'mutate', 'recipes.store', 'create-recipe'],
                    ['get', '/manufacturing/recipes/{recipe}', 'recipe', 'recipes.show', 'view'],
                    ['delete', '/manufacturing/recipes/{recipe}', 'mutate', 'recipes.destroy', 'delete-recipe'],
                    ['get', '/manufacturing/create', 'form', 'create', 'create'],
                    ['post', '/manufacturing', 'mutate', 'store', 'create'],
                    ['get', '/manufacturing/{production}', 'show', 'show', 'view'],
                    ['delete', '/manufacturing/{production}', 'mutate', 'destroy', 'delete'],
                    ['post', '/manufacturing/{production}/post', 'mutate', 'post', 'post'],
                    ['post', '/manufacturing/{production}/reverse', 'mutate', 'reverse', 'reverse'],
                ] as [$verb, $path, $method, $name, $ability]) {
                    Route::{$verb}($path, [App\Http\Controllers\Tenant\ManufacturingController::class, $method])
                        ->defaults('manufacturingAbility', $ability)->name('manufacturing.'.$name)->can('manufacturing.'.$ability);
                }
                foreach (['cashiers'] as $resource) {
                    foreach ([
                        ['get', '', 'index', 'index', 'view'],
                        ['get', '/create', 'form', 'create', 'create'],
                        ['post', '', 'save', 'store', 'create'],
                        ['get', '/{record}/edit', 'form', 'edit', 'update'],
                        ['put', '/{record}', 'save', 'update', 'update'],
                        ['delete', '/{record}', 'change', 'destroy', 'delete'],
                    ] as [$verb, $path, $method, $name, $ability]) {
                        Route::{$verb}('/'.$resource.$path, [App\Http\Controllers\Tenant\FinanceController::class, $method])
                            ->defaults('financeResource', $resource)->defaults('financeAbility', $resource === 'cashiers' && $ability === 'view' ? 'browse' : $ability)
                            ->name($resource.'.'.$name)->can($resource.'.'.($resource === 'cashiers' && $ability === 'view' ? 'browse' : $ability));
                    }
                }
                Route::get('/cashiers/{record}', [App\Http\Controllers\Tenant\FinanceController::class, 'show'])
                    ->defaults('financeResource', 'cashiers')->defaults('financeAbility', 'browse')->name('cashiers.show')->can('cashiers.browse');
                Route::patch('/cashiers/{record}/set-default', [App\Http\Controllers\Tenant\FinanceController::class, 'change'])
                    ->defaults('financeResource', 'cashiers')->defaults('financeAbility', 'set-default')
                    ->name('cashiers.set-default')->can('cashiers.set-default');
                Route::get('/partner-cash/create', [App\Http\Controllers\Tenant\PartnerCashController::class, 'create'])->name('partner-cash.create');
                Route::post('/partner-cash', [App\Http\Controllers\Tenant\PartnerCashController::class, 'store'])->name('partner-cash.store');
                Route::post('/partner-cash/{entry}/reverse', [App\Http\Controllers\Tenant\PartnerCashController::class, 'store'])->name('partner-cash.reverse');
                Route::get('/cash-postings', [App\Http\Controllers\Tenant\CashPostingController::class, 'index'])->name('cash-postings.index')->can('cash-postings.view');
                Route::get('/cash-postings/create', [App\Http\Controllers\Tenant\CashPostingController::class, 'create'])->name('cash-postings.create')->can('cash-postings.view');
                Route::post('/cash-postings', [App\Http\Controllers\Tenant\CashPostingController::class, 'store'])->name('cash-postings.store')->can('cash-postings.view');
                Route::post('/cash-postings/{posting}/reverse', [App\Http\Controllers\Tenant\CashPostingController::class, 'store'])->name('cash-postings.reverse')->can('cash-postings.reverse');
                foreach (['change-rate', 'set-default'] as $operation) {
                    Route::patch('/currencies/{record}/'.$operation, [App\Http\Controllers\Tenant\ReferenceDataController::class, 'currency'])
                        ->defaults('currencyOperation', $operation)
                        ->name('currencies.'.$operation)->can('currencies.'.$operation);
                }
            });

            Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
            Route::put('/profile/password', App\Http\Controllers\Tenant\PasswordController::class)
                ->middleware('throttle:5,1')->name('profile.password');

            Route::middleware('can:manage-users')->group(function (): void {
                Route::controller(App\Http\Controllers\Tenant\UserManagementController::class)->name('users.')->group(function (): void {
                    Route::get('/users/export', 'export')->name('export')->can('users.export');
                    Route::get('/users', 'index')->name('index');
                    Route::get('/users/create', 'create')->name('create');
                    Route::post('/users', 'store')->name('store');
                    Route::get('/users/{user}/edit', 'edit')->name('edit');
                    Route::put('/users/{user}', 'update')->name('update');
                    Route::patch('/users/{user}/status', 'status')->name('status');
                    Route::delete('/users/{user}', 'destroy')->name('destroy');
                    Route::get('/users/{user}/databases', 'databases')->name('databases');
                    Route::put('/users/{user}/databases', 'updateDatabases')->name('databases.update');
                    Route::get('/users/{user}', 'show')->name('show');
                });
                Route::resource('roles', App\Http\Controllers\Tenant\RoleManagementController::class)->except('show');
                Route::middleware(['feature:apps.customers', 'require-operational-database', 'open-operational-database'])
                    ->controller(App\Http\Controllers\Tenant\CustomerAppAccountController::class)->group(function (): void {
                        Route::get('/users/{user}/customer-app', 'show')->name('users.customer-app');
                        Route::put('/users/{user}/customer-app', 'update')->name('users.customer-app.update');
                    });
            });

            Route::controller(DashboardController::class)->group(function () {
                Route::get('/dashboard', 'index')->name('dashboard');
                Route::get('/profile', 'profile')->name('profile');
                Route::get('/settings', 'settings')->name('settings')->can('settings.view');
                Route::put('/settings', 'updateSettings')->name('settings.update')->can('settings.update');
                Route::put('/settings/money', 'updateMoneySettings')->name('settings.money.update')->can('settings.update');
                Route::put('/settings/regional', 'updateRegionalSettings')->name('settings.regional.update')->can('settings.update');
            });

            // For database managers, listing/selecting stays reachable even when the currently
            // selected operational database has become unavailable — that is exactly the
            // screen a user needs in order to switch away from it (Spec §16).
            Route::controller(OperationalDatabaseController::class)->name('operational-databases.')->group(function () {
                Route::get('/databases', 'index')->name('index')->can('databases.view');
                Route::post('/databases/select', 'select')->name('select')->can('databases.select');
                Route::get('/databases/{database}', 'show')->whereUlid('database')->name('show')->can('databases.view');
                Route::get('/databases/{database}/download', 'download')->whereUlid('database')->name('download')->can('databases.download')->middleware('throttle:3,1');
                foreach (['deactivate', 'archive', 'restore'] as $operation) {
                    Route::post('/databases/{database}/'.$operation, 'change')->whereUlid('database')
                        ->defaults('databaseOperation', $operation)->name($operation)
                        ->can($operation === 'deactivate' ? 'databases.select' : 'databases.'.$operation);
                }
            });

            Route::controller(DatabaseManagementController::class)
                ->name('database-management.')
                ->group(function (): void {
                    Route::get('/databases/manage', 'index')->name('index')->can('databases.manage-access');
                    Route::get('/databases/create', 'create')->name('create')->can('databases.create');
                    Route::post('/databases', 'store')->name('store')->can('databases.create');
                    Route::put('/databases/{database}/access', 'updateAccess')->name('access')->can('databases.manage-access');
                });

            // Re-scope all three managers once the operational database is resolved, so
            // cache keys, queue payloads and storage roots all include
            // `db:{operationalDatabaseUlid}` (Spec §36).
            //
            // Each route carries its own `can:` ability, and that ability is the
            // single source of truth: it authorises the request *and* drives the
            // side-nav entry, whose visibility is derived from this route rather
            // than declared in the nav array. Reading routes ask for
            // `materials.view`, which any write verb implies (HasRoles::IMPLIES)
            // — so a user who may create or edit a material can also see it.
            Route::middleware([
                'require-operational-database',
                'open-operational-database',
                'scoped-cache',
                'scoped-queue',
                'scoped-storage',
            ])
                ->controller(MaterialController::class)
                ->name('materials.')
                ->group(function (): void {
                    Route::get('/materials', 'index')->name('index')->can('materials.browse');
                    Route::get('/materials/create', 'create')->name('create')->can('materials.create');
                    // Declared *after* `/materials/create` on purpose: a literal
                    // segment placed after a parameter of the same name is
                    // never reached, because the parameter matches first and
                    // "create" would be looked up as a material id.
                    Route::get('/materials/{material}', 'show')->name('show')->can('materials.browse');
                    Route::post('/materials/{material}/expenses', 'allocateExpense')->name('expenses.store')->can('materials.view')->can('accounting.allocate');
                    Route::get('/materials/{material}/move', 'moveForm')->name('move-form')->can('materials.update');
                    Route::patch('/materials/{material}/move', 'move')->name('move')->can('materials.update');
                    Route::post('/materials', 'store')->name('store')->can('materials.create');
                    Route::put('/materials/{material}', 'update')->name('update')->can('materials.update');
                    Route::delete('/materials/{material}', 'destroy')->name('destroy')->can('materials.delete');
                });
        });
    });
