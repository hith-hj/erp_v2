<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\File;

/**
 * Prunes the side-nav definition down to what the signed-in user may see.
 *
 * The layouts describe the whole navigation as plain arrays and hand the result
 * to the shell; this is the single place that decides which entries survive.
 *
 * Two optional keys drive the decision, and they are OR-ed together:
 *
 *   'roles'   => ['admin', 'manager']  — visible to any of these roles
 *   'ability' => 'databases.*'         — visible to holders of the permission
 *
 * An item with neither key is visible to everyone. `ability` accepts the same
 * wildcard form as User::hasPermission(), so `databases.*` covers a specific
 * ability such as `databases.view`.
 *
 * This is presentation only — it hides links a user cannot use. It is NOT an
 * authorization boundary: every route behind a hidden entry must still be
 * protected by its own middleware / Gate.
 */
final class Navigation
{
    public static function forType(string $type, ?Authenticatable $user): array
    {
        $path = $type === 'central' ?
            __DIR__.'/../../resources/data/central_navItems.php' :
            __DIR__.'/../../resources/data/tenant_navItems.php';

        if (File::exists($path)) {
            $groups = require $path;
        } else {
            return [];
        }

        return self::visible($groups, $user);
    }

    /**
     * @param  array<int, array<string, mixed>>  $groups
     * @return array<int, array<string, mixed>>
     */
    public static function visible(array $groups, ?Authenticatable $user): array
    {
        $visible = [];

        foreach ($groups as $group) {
            $items = self::visibleItems($group['items'] ?? [], $user);

            // Drop emptied groups entirely, otherwise the shell renders a bare
            // wrapper (and, for labelled groups, a divider above nothing).
            if ($items === []) {
                continue;
            }

            $group['items'] = $items;
            $visible[] = $group;
        }

        return $visible;
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array<string, mixed>>
     */
    private static function visibleItems(array $items, ?Authenticatable $user): array
    {
        $visible = [];

        foreach ($items as $item) {
            if (! self::allowed($item, $user)) {
                continue;
            }

            // Submenus recurse: a parent loses the children the user cannot see
            // and is dropped when nothing is left to show.
            if (! empty($item['items'])) {
                $children = self::visibleItems($item['items'], $user);

                if ($children === []) {
                    continue;
                }

                $item['items'] = $children;
            }

            $visible[] = $item;
        }

        return $visible;
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private static function allowed(array $item, ?Authenticatable $user): bool
    {
        // Guests never see the shell's side-nav, so nothing is filtered out
        // here; this keeps the definition intact for the guest layout.
        if ($user === null) {
            return true;
        }

        $roles = $item['roles'] ?? [];
        $ability = $item['ability'] ?? null;

        if ($roles === [] && $ability === null) {
            return true;
        }

        foreach ((array) $roles as $role) {
            if (method_exists($user, 'hasRole') && $user->hasRole($role)) {
                return true;
            }
        }

        return $ability !== null
            && method_exists($user, 'hasPermission')
            && $user->hasPermission($ability);
    }
}
