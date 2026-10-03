<?php

declare(strict_types=1);

use App\Models\Primary\Permission;
use App\Models\Primary\Role;
use App\Models\Primary\User;
use App\Support\Navigation;
use Database\Seeders\Primary\RbacSeeder;

uses(Tests\TestCase::class);

beforeEach(function () {
    $this->seed(RbacSeeder::class);
});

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
 * Builds the shape the layouts hand to the shell: groups of items, where an
 * item may carry `roles` / `ability` constraints and nested `items`.
 */
function navFixture(): array
{
    return [
        [
            'label' => 'Management',
            'items' => [
                ['label' => 'Dashboard', 'ability' => null],
                ['label' => 'Databases', 'ability' => 'databases.*'],
            ],
        ],
        [
            'label' => 'Admin only',
            'items' => [
                ['label' => 'Users', 'roles' => ['admin']],
            ],
        ],
        [
            'label' => 'Nested',
            'items' => [
                [
                    'label' => 'Parent',
                    'ability' => 'databases.*',
                    'items' => [
                        ['label' => 'Child open', 'ability' => null],
                        ['label' => 'Child guarded', 'roles' => ['admin']],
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

it('keeps unconstrained entries and drops ones the role cannot reach', function () {
    $groups = Navigation::visible(navFixture(), navUser('plain'));

    expect(navLabels($groups))->toBe(['Dashboard']);
});

it('shows wildcard-permission entries to a role that holds the grant', function () {
    $groups = Navigation::visible(navFixture(), navUser('manager', ['databases.*']));

    // `manager` holds `databases.*` but is not an admin, so the role-gated
    // 'Users' entry and the nested 'Child guarded' both stay hidden.
    expect(navLabels($groups))->toBe(['Dashboard', 'Databases', 'Parent', 'Child open']);
});

it('shows role-gated entries to an admin', function () {
    // Mirrors the seeded `admin` role, which holds every grant.
    $labels = navLabels(Navigation::visible(
        navFixture(),
        navUser('admin', ['databases.*', 'users.*'])
    ));

    expect($labels)->toBe([
        'Dashboard', 'Databases', 'Users', 'Parent', 'Child open', 'Child guarded',
    ]);
});

it('drops a group once its last item is filtered out', function () {
    $labels = array_column(Navigation::visible(navFixture(), navUser('plain')), 'label');

    // 'Management' keeps Dashboard; 'Admin only' and 'Nested' go entirely.
    expect($labels)->toBe(['Management']);
});

it('prunes nested items and removes a parent left with no children', function () {
    $groups = Navigation::visible([
        ['label' => 'G', 'items' => [
            [
                'label' => 'Parent',
                'ability' => 'databases.*',
                'items' => [
                    ['label' => 'Kept', 'ability' => null],
                    ['label' => 'Dropped', 'roles' => ['admin']],
                ],
            ],
        ]],
    ], navUser('manager', ['databases.*']));

    expect(array_column($groups[0]['items'][0]['items'], 'label'))->toBe(['Kept']);

    // A role that cannot see the parent at all takes the whole group with it,
    // even though the child itself carries no constraint.
    expect(Navigation::visible([
        ['label' => 'G', 'items' => [
            ['label' => 'Parent', 'ability' => 'databases.*', 'items' => [
                ['label' => 'Kept', 'ability' => null],
            ]],
        ]],
    ], navUser('plain')))->toBe([]);
});

it('fails closed for a user model without rbac methods', function () {
    // Central users expose neither hasRole() nor hasPermission(). A constrained
    // entry therefore cannot be proven visible, so it is hidden rather than
    // shown on trust. Unconstrained entries are unaffected.
    $central = new App\Models\Central\User(['name' => 'Root']);

    expect(navLabels(Navigation::visible(navFixture(), $central)))
        ->toBe(['Dashboard']);
});

it('leaves the definition intact when there is no user', function () {
    expect(navLabels(Navigation::visible(navFixture(), null)))
        ->toBe(['Dashboard', 'Databases', 'Users', 'Parent', 'Child open', 'Child guarded']);
});
