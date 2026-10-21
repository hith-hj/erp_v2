<?php

declare(strict_types=1);

use App\Models\Primary\Permission;
use App\Models\Primary\Role;
use App\Models\Primary\User;
use App\Support\Navigation;
use Database\Seeders\Primary\RbacSeeder;
use Illuminate\Support\Facades\Route;

uses(Tests\TestCase::class);

it('filters standalone items using their route permissions', function () {
    $user = navUser('plain');
    $items = Navigation::visible([
        ['label' => 'Dashboard', 'route' => 'nav.dashboard', 'url' => '/dashboard'],
        ['label' => 'Materials', 'route' => 'nav.materials.index', 'url' => '/materials'],
    ], $user);

    expect(array_column($items, 'label'))->toBe(['Dashboard']);
});

beforeEach(function () {
    $this->seed(RbacSeeder::class);

    registerNavRoutes();
});

/**
 * Register the routes the fixture points at, exactly as the app declares them:
 * the authorization requirement lives on the route, not on the nav entry.
 */
function registerNavRoutes(): void
{
    Route::get('/_nav/dashboard', fn () => '')->name('nav.dashboard');
    Route::get('/_nav/databases', fn () => '')->name('nav.databases.index')->can('manage-databases');
    Route::get('/_nav/databases/select', fn () => '')->name('nav.databases.select')->can('manage-databases');
    Route::get('/_nav/materials', fn () => '')->name('nav.materials.index')->can('materials.view');
    Route::get('/_nav/materials/create', fn () => '')->name('nav.materials.create')->can('materials.create');
    Route::get('/_nav/users', fn () => '')->name('nav.users.index')->can('users.view');
}

/**
 * A user holding exactly the named role, with exactly the named permissions.
 *
 * Grants are synced rather than attached, so the result never depends on what
 * another test (or the seeder) left behind on the shared role rows.
 */
function navUser(string $role, array $permissions = []): User
{
    $user = User::factory()->create();
    $model = Role::firstOrCreate(['name' => $role]);
    $model->permissions()->sync(
        array_map(
            static fn (string $name) => Permission::firstOrCreate(['name' => $name])->id,
            $permissions
        )
    );
    $user->roles()->sync([$model->id]);

    return $user->fresh();
}

/**
 * The shape the layouts hand to the shell: groups of items where an item names
 * the screen its link opens under `route`, and the route names it highlights
 * for under `routes`. There is deliberately no `ability` or `roles` key —
 * visibility is read from those routes.
 */
function navFixture(): array
{
    return [
        [
            'label' => 'Management',
            'items' => [
                ['label' => 'Dashboard', 'route' => 'nav.dashboard', 'routes' => ['nav.dashboard']],
                ['label' => 'Databases', 'route' => 'nav.databases.index', 'routes' => ['nav.databases.*']],
            ],
        ],
        [
            'label' => 'Operations',
            'items' => [
                ['label' => 'Materials', 'route' => 'nav.materials.index', 'routes' => ['nav.materials.*']],
            ],
        ],
        [
            'label' => 'Administration',
            'items' => [
                ['label' => 'Users', 'route' => 'nav.users.index', 'routes' => ['nav.users.*']],
            ],
        ],
        [
            'label' => 'Nested',
            'items' => [
                [
                    'label' => 'Parent',
                    'route' => 'nav.materials.index',
                    'routes' => ['nav.materials.*'],
                    'items' => [
                        ['label' => 'Child open', 'route' => 'nav.dashboard', 'routes' => ['nav.dashboard']],
                        ['label' => 'Child guarded', 'route' => 'nav.users.index', 'routes' => ['nav.users.*']],
                    ],
                ],
            ],
        ],
    ];
}

/**
 * Every label in the tree, parents and nested children alike.
 *
 * @return array<int, string>
 */
function navLabels(array $groups): array
{
    $labels = [];

    $walk = function (array $items) use (&$walk, &$labels): void {
        foreach ($items as $item) {
            $labels[] = $item['label'];

            if (! empty($item['items'])) {
                $walk($item['items']);
            }
        }
    };

    foreach ($groups as $group) {
        $walk($group['items']);
    }

    return $labels;
}

it('keeps unguarded entries and drops ones the user cannot reach', function () {
    $groups = Navigation::visible(navFixture(), navUser('plain'));

    // Only Dashboard is unguarded; the other screens require permissions.
    expect(navLabels($groups))->toBe(['Dashboard']);
});

it('shows a permission-gated entry to a holder of that permission', function () {
    $groups = Navigation::visible(navFixture(), navUser('manager', ['materials.*']));

    // `materials.*` reveals Materials and the nested `Parent` (plus its
    // unguarded `Child open`); it says nothing about Users, so the
    // `users.*`-gated entry and `Child guarded` stay hidden.
    expect(navLabels($groups))->toBe(['Dashboard', 'Materials', 'Parent', 'Child open']);
});

it('shows database navigation only to delegated database managers', function () {
    expect(navLabels(Navigation::visible(navFixture(), navUser('database-manager', ['databases.manage']))))
        ->toBe(['Dashboard', 'Databases']);
});

it('shows a write-only grant because it implies the read verb', function () {
    // The landing route asks for `materials.view`, which every write verb
    // implies (HasRoles::IMPLIES) — a user who may create a material can also
    // open the list, so the entry must be shown.
    $groups = Navigation::visible(navFixture(), navUser('clerk', ['materials.create']));

    expect(navLabels($groups))->toBe(['Dashboard', 'Materials', 'Parent', 'Child open']);
});

it('gates an entry on its landing route, not on every route it highlights', function () {
    // The wider `routes` pattern also matches the unguarded dashboard, but the
    // landing route is the screen the link opens — and the screen the user would
    // be denied. The entry must therefore stay hidden.
    $groups = Navigation::visible([
        ['label' => 'G', 'items' => [
            [
                'label' => 'Landing gated',
                'route' => 'nav.users.index',
                'routes' => ['nav.users.*', 'nav.dashboard'],
            ],
        ]],
    ], navUser('plain'));

    expect($groups)->toBe([]);
});

it('shows every entry to an admin', function () {
    $labels = navLabels(Navigation::visible(
        navFixture(),
        navUser('admin', ['materials.*', 'users.*'])
    ));

    expect($labels)->toBe([
        'Dashboard', 'Databases', 'Materials', 'Users', 'Parent', 'Child open', 'Child guarded',
    ]);
});

it('drops a group once its last item is filtered out', function () {
    $labels = array_column(Navigation::visible(navFixture(), navUser('plain')), 'label');

    // 'Management' keeps Dashboard; the other three groups go.
    expect($labels)->toBe(['Management']);
});

it('prunes nested items and removes a parent left with no children', function () {
    $groups = Navigation::visible([
        ['label' => 'G', 'items' => [
            [
                'label' => 'Parent',
                'route' => 'nav.materials.index',
                'routes' => ['nav.materials.*'],
                'items' => [
                    ['label' => 'Kept', 'route' => 'nav.dashboard', 'routes' => ['nav.dashboard']],
                    ['label' => 'Dropped', 'route' => 'nav.users.index', 'routes' => ['nav.users.*']],
                ],
            ],
        ]],
    ], navUser('manager', ['materials.*']));

    expect(array_column($groups[0]['items'][0]['items'], 'label'))->toBe(['Kept']);

    // A user who cannot reach the parent takes the whole group with it, even
    // though the child itself carries no requirement.
    expect(Navigation::visible([
        ['label' => 'G', 'items' => [
            ['label' => 'Parent', 'route' => 'nav.materials.index', 'routes' => ['nav.materials.*'], 'items' => [
                ['label' => 'Kept', 'route' => 'nav.dashboard', 'routes' => ['nav.dashboard']],
            ]],
        ]],
    ], navUser('plain')))->toBe([]);
});

it('fails closed for a user model without rbac methods', function () {
    // Central users expose no RBAC. A permission-gated route therefore cannot
    // be proven visible, so its entry is hidden; unguarded entries survive.
    $central = new App\Models\Central\User(['name' => 'Root']);

    expect(navLabels(Navigation::visible(navFixture(), $central)))
        ->toBe(['Dashboard']);
});

it('leaves the definition intact when there is no user', function () {
    expect(navLabels(Navigation::visible(navFixture(), null)))
        ->toBe(['Dashboard', 'Databases', 'Materials', 'Users', 'Parent', 'Child open', 'Child guarded']);
});
