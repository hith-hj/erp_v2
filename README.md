# ERP multitenancy base

Laravel 12 foundation for a multi-tenant ERP. Per-tenant **multi-database**
tenancy: each tenant owns its own databases, isolated by connection, with the
serving connection resolved per request.

This is the base layer. ERP domain features (inventory, invoicing, ledgers) are
built on top of it.

## Tenant user administration

Tenant administrators can open **Users** and **Roles and permissions** to create
and edit employees, assign roles and additional permissions, grant or revoke
operational databases, review user audit history, suspend or activate accounts,
and delete accounts. User administration does not require selecting an operational
database. Only the `admin` role can administer users and database access.

Suspended accounts cannot sign in or continue an existing session. Deletion
revokes grants and preserves the account and audit history for read-only review.
An administrator cannot suspend, delete, or demote their own account. The admin
role is protected; custom roles can be created and assigned permissions from the
application's permission catalog. Direct user permissions add to role permissions.

After updating an existing installation, run `php artisan tenant:migrate-primary`
to add account status, soft deletion, and direct permission assignments to each
tenant primary database. Existing accounts remain active. No operational database
migration is required for user administration.

## The three databases per tenant

| Database | Connection | Holds | Migrations |
|---|---|---|---|
| **central** | `central` | tenants, domains, database registry, plans, central users | `database/migrations/central` |
| **primary** | `primary` | tenant users, roles/permissions, settings, `activity_log` | `database/migrations/primary` |
| **operational** | `operational` | tenant business data — ERP records | `database/migrations/operational` |

A tenant may own several operational databases and exactly one default.
Switching them swaps the serving `operational` connection for that request.

Operational migrations are shared between SQLite and MySQL — portable
Blueprint column types only, so the same file runs against both drivers.

## Docs

| File | What it is |
|---|---|
| **[`docs/erp-conventions.md`](docs/erp-conventions.md)** | **Start here.** Rules every ERP feature follows: table shape, `OperationalModel`, optimistic locking, the audit trail, and the cross-database consistency rule. |

## Setup

```bash
composer run setup     # install, .env, key:generate, migrate, npm install, build
composer run fresh     # wipe and re-seed every database (development)
composer run dev       # serve + queue + vite
```

## Translations

The interface supports English (`en`) and Arabic (`ar`), with right-to-left layout for Arabic. The language selector stores the choice in the session. Interface messages live in `lang/en.json` and `lang/ar.json`; authentication, validation, and pagination messages use the framework language files under `lang/`. Wrap interface text in `__()`, add matching entries to both JSON catalogues, and use named placeholders such as `:name` for dynamic values. Keep user-entered names and technical identifiers unchanged. `PresentationTest` checks catalogue parity, replacement parameters, and Arabic login feedback; `UserManagementTest` checks Arabic user and role screens.

## Testing

```bash
composer run check     # Pint, then the full test suite
composer run test      # tests only
composer run testp     # tests with parallel
```

Pest 3, against in-memory/temp SQLite. Suites:

- `tests/Unit` — database layer, models, tenancy context
- `tests/Feature/Central` — central host: auth, tenant management, handoff
- `tests/Feature/Tenant` — tenant host: login, routing, record selection
- `tests/Feature/Tenancy` — isolation contracts: cache, queue, storage, sessions, route groups
- `tests/Feature/Console` — artisan commands

CI runs `pint --test` then `composer run test` (`.github/workflows/tests.yml`).
Locally `composer run check` does both, but note it *fixes* style rather than
checking it — CI uses `--test` so violations fail the build instead of being
silently rewritten.

## Vocabulary

The domain term is **operational database** — not "data source". It appears in
class names, route names, session keys, config keys and cache prefixes. If you
find "data source" in new code, it is a mistake.
