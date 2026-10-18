<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;
// Aliased: the concrete Route class is imported above for the ability helper.
use Illuminate\Support\Facades\Route as RouteFacade;
use Illuminate\Support\Str;

/**
 * Prunes the side-nav definition down to what the signed-in user may see.
 *
 * The layouts describe the whole navigation as plain arrays and hand the result
 * to the shell; this is the single place that decides which entries survive.
 *
 * Visibility is derived from the route an entry points at, never declared on
 * the entry itself. Each entry names the screen its link opens under `route`
 * (and the route names it highlights for under `routes`); this class reads the
 * `can:` middleware — the one `Route::can('ability')` installs — off that route
 * and asks the Gate whether the signed-in user holds the ability:
 *
 *   Route::get('/materials', ...)->can('materials.view');
 *
 * Because the Gate resolves the ability against the user's roles and
 * permissions at request time, a menu entry follows whatever RBAC the database
 * currently holds; no role or permission is repeated in the nav array.
 *
 *   * the landing route is the source of truth, so an entry is shown exactly
 *     when the user can open the link — never a link that would 403;
 *   * a write verb satisfies its resource's read verb (see HasRoles::IMPLIES),
 *     so a user who may create or edit a material also sees the list;
 *   * an entry whose route declares no `can:` ability is visible to every
 *     authenticated user;
 *   * an entry without a `route` falls back to the union of the abilities its
 *     `routes` patterns require, satisfied by any one of them (OR);
 *   * submenus recurse, and a parent or group is dropped once nothing it
 *     contains survives.
 *
 * This is presentation only — it hides links a user cannot use. Access is
 * enforced by the very `can:` middleware this filter mirrors, which is the
 * source of truth it follows.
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
            if (isset($group['route']) || isset($group['url'])) {
                array_push($visible, ...self::visibleItems([$group], $user));

                continue;
            }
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

        $abilities = self::abilities($item);

        // A route with no authorization requirement is open to every
        // authenticated user, so its entry stays visible.
        if ($abilities === []) {
            return true;
        }

        $gate = Gate::forUser($user);

        foreach ($abilities as $ability) {
            if ($gate->allows($ability)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The Gate abilities that decide whether the entry can be reached.
     *
     * @param  array<string, mixed>  $item
     * @return array<int, string>
     */
    private static function abilities(array $item): array
    {
        // The landing route is the screen this entry's link opens, so its
        // requirement is the one that matters: reading only it guarantees the
        // link is never shown to a user who would be denied the screen.
        $landing = $item['route'] ?? null;

        if (is_string($landing) && $landing !== '') {
            $route = self::routeByName($landing);

            return $route instanceof Route ? array_values(array_unique(self::abilitiesOf($route))) : [];
        }

        // Fallback for an entry without a landing route: the union of what every
        // route under `routes` requires, satisfied by any one of them.
        $patterns = $item['routes'] ?? null;

        if ($patterns === null) {
            return [];
        }

        $abilities = [];

        foreach (RouteFacade::getRoutes()->getRoutes() as $route) {
            $name = $route->getName();

            if ($name === null || ! self::matches((array) $patterns, $name)) {
                continue;
            }

            $abilities = array_merge($abilities, self::abilitiesOf($route));
        }

        return array_values(array_unique($abilities));
    }

    /**
     * The registered route with the given name, or null.
     *
     * The collection's name lookup is only rebuilt once after the framework
     * boots, so a route registered later (a package, or a route declared in a
     * test) is not in it even though it carries the name. Falling back to a scan
     * keeps the filter correct for those too — and an entry whose route cannot
     * be found is treated as unguarded rather than silently denied.
     */
    private static function routeByName(string $name): ?Route
    {
        $route = RouteFacade::getRoutes()->getByName($name);

        if ($route instanceof Route) {
            return $route;
        }

        foreach (RouteFacade::getRoutes()->getRoutes() as $candidate) {
            if ($candidate->getName() === $name) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * The Gate abilities a route requires, read from the `can:` middleware
     * Laravel's Route::can() installs.
     *
     * @return array<int, string>
     */
    private static function abilitiesOf(Route $route): array
    {
        $abilities = [];

        foreach ($route->gatherMiddleware() as $middleware) {
            if (is_string($middleware) && str_starts_with($middleware, 'can:')) {
                // `can:<ability>` or `can:<ability>,<arguments…>`.
                $ability = strtok(mb_substr($middleware, 4), ',');

                if (is_string($ability) && $ability !== '') {
                    $abilities[] = $ability;
                }
            }
        }

        return $abilities;
    }

    /**
     * @param  array<int, string>  $patterns
     */
    private static function matches(array $patterns, string $name): bool
    {
        foreach ($patterns as $pattern) {
            if (Str::is((string) $pattern, $name)) {
                return true;
            }
        }

        return false;
    }
}
