<?php

declare(strict_types=1);

namespace App\Services\Tenancy;

use Illuminate\Cache\CacheManager;
use Illuminate\Config\Repository as Config;
use Illuminate\Support\Facades\DB;

/**
 * Tenant/operational database aware cache key prefixing (Step 12.1 / Spec §36).
 *
 * Every cache key is prefixed with the tenancy scope it belongs to, so a
 * tenant can never read another tenant's (or the central app's) cache entry:
 *
 *   tenant = null            → `central:`
 *   tenant set, no ds        → `tenant:{tenantUlid}:`
 *   tenant + ds set          → `tenant:{tenantUlid}:ds:{dsUlid}:`
 *
 * The prefix always *replaces* the store prefix, which is why the central
 * scope (`central:`) can never collide with a tenant scope (every tenant
 * prefix starts with `tenant:`).
 *
 * Only ULIDs taken from the request-scoped contexts are ever used — never
 * request input (Spec §27, §36).
 */
final class TenantAwareCacheManager
{
    /**
     * Prefix used for the central (no-tenant) context.
     */
    public const CENTRAL_PREFIX = 'central:';

    public function __construct(
        private Config $config,
        private CacheManager $cache,
        private TenantContext $tenantContext,
        private OperationalDatabaseContext $operationalDatabaseContext,
    ) {}

    /**
     * The prefix for the currently resolved tenancy scope.
     */
    public function prefix(): string
    {
        $tenant = $this->tenantContext->tenant();

        if ($tenant === null) {
            return self::CENTRAL_PREFIX;
        }

        $prefix = 'tenant:'.$tenant->id.':';

        $operationalDatabase = $this->operationalDatabaseContext->operationalDatabase();

        if ($operationalDatabase !== null) {
            $prefix .= 'ds:'.$operationalDatabase->id.':';
        }

        return $prefix;
    }

    /**
     * Apply the scope prefix to a cache store and drop the memoised store
     * instance so the next resolution picks the new prefix up.
     *
     * Idempotent: calling it again after the operational database changed re-scopes the
     * very same store to `tenant:{ulid}:ds:{dsUlid}:` (Steps 12.2, 12.7).
     *
     * @return string the applied prefix
     */
    public function apply(?string $store = null): string
    {
        $store ??= (string) $this->config->get('cache.default');

        $prefix = $this->prefix();

        $this->config->set('cache.stores.'.$store.'.prefix', $prefix);

        // Config alone is not enough: stores are memoised once resolved.
        $this->cache->forgetDriver($store);

        return $prefix;
    }

    /**
     * Flush **only** the current scope's keys (Step 12.1 / Spec §36).
     *
     * The `database` driver (the production default) is flushed by deleting
     * the rows whose key carries the current prefix. Redis scopes `flush()`
     * to its key prefix natively. Stores without a per-key prefix — `file`,
     * `array`, `memcached` — have no way to express a partial flush, so they
     * fall back to their own full flush.
     */
    public function flush(?string $store = null): void
    {
        $store ??= (string) $this->config->get('cache.default');

        $prefix = $this->apply($store);

        if ($this->config->get('cache.stores.'.$store.'.driver') === 'database') {
            $this->flushDatabaseScope($store, $prefix);
        } else {
            $this->cache->store($store)->flush();
        }

        // The scoped instance is no longer valid for the next scope.
        $this->cache->forgetDriver($store);
    }

    /**
     * Forget one key inside the current tenancy scope.
     *
     * Re-applies the prefix first, because the store is memoised and may still
     * be bound to a previous scope. Callers pass the *unprefixed* key: the
     * scope prefix is added by the store, which is what keeps a tenant from
     * ever addressing another tenant's entry.
     */
    public function forget(string $key, ?string $store = null): bool
    {
        $store ??= (string) $this->config->get('cache.default');

        $this->apply($store);

        return (bool) $this->cache->store($store)->forget($key);
    }

    /**
     * Delete the cache (and cache-lock) rows belonging to one prefix.
     */
    private function flushDatabaseScope(string $store, string $prefix): void
    {
        $connection = DB::connection($this->config->get('cache.stores.'.$store.'.connection'));

        $tables = [
            (string) $this->config->get('cache.stores.'.$store.'.table', 'cache'),
            $this->config->get('cache.stores.'.$store.'.lock_table'),
        ];

        foreach ($tables as $table) {
            if (! is_string($table) || $table === '') {
                continue;
            }

            $connection->table($table)->where('key', 'like', $prefix.'%')->delete();
        }
    }
}
