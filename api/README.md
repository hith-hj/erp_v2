# Tenant app APIs

Import the three Postman collections in [collections](collections/). Point `central_url` at the central HTTPS host and set `api_base_url` from the tenant dashboard QR code.

For an existing installation, run `php artisan tenant:migrate-primary` and `php artisan tenant:migrate-operational` before granting app access. Central admins can grant access during tenant creation or under **App access** on the tenant's central detail page.

## Setup and sign-in

Configure the central origin in the mobile app build. Send the scanned URL and the app's own channel to `POST /api/v1/app-setup/verify` on that origin. Only use the returned `api_base_url` after a successful verification. Use standard HTTPS certificate and hostname verification and keep credential-bearing requests on that origin. The dashboard QR contains the API URL only.

Sign in at `POST {api_base_url}/session`. Use the returned `access_token` as a bearer token for that app and tenant. The token expires after 12 hours. `DELETE {api_base_url}/session` revokes the current token. Operational requests use the tenant's selected operational database and require its database grant.

## Documents

- Admin can read trade documents and the supported catalogue resources with the corresponding web permissions.
- Sales can create a sale draft and read sale documents created by the signed-in user.
- Customers can create a sale draft and read their own documents for the linked customer. A tenant administrator sets the link under the user's **Customers app** action. The user also needs a grant for the selected operational database.

Supply decimal quantities as strings. The Sales API also accepts decimal price strings. Use a new `request_key` for each new draft and reuse the same key and payload when retrying that draft. Both write collections leave posting and settlement to the existing web workflow.

## Customer catalogue and pricing

Staff with **Customer prices → Edit** set orderable unit prices under **Materials → material → Customer prices**. Grant **Materials → View** for catalogue navigation and **Customer prices → View** for read-only access. The tenant admin role includes pricing access by default. Run `php artisan tenant:sync-permissions --tenant=<tenant-ulid>` on an existing installation to register the new permissions before assigning them.

Only active products and units with a price in the current default currency appear in the catalogue. An empty price removes that unit from the catalogue. Changing the default currency requires setting prices in that currency.

Use `GET {api_base_url}/catalogue?search=...` with a Customers token. The response includes `defaults.inventory`, `defaults.currency`, and paginated `products`. Each product includes its orderable units and their unit prices as decimal strings. Its `default_unit_id` is available when the material's default unit has a price.

To create an order draft, submit `request_key` and `lines` containing `material_id`, `quantity`, and an optional `unit_id`. The server takes the buyer from the customer account and uses the active default inventory, default currency, and current catalogue price. It uses the material's default unit when `unit_id` is omitted. Repeat requests with the same key and payload return the original draft at its recorded price.

The Admin catalogue currently exposes materials, material units, inventories, balances, stock movements, cashiers, cash postings, recipes, production runs, budgets, currencies, partners, units, partner types, and expense categories. It also offers accounting activity, cash ledger, material statistics, and per-material inventory distribution.

Accounting allocations accept material_id and expense_id directly. Material cost accounts and account-type catalogue endpoints have been removed; no compatibility aliases are provided.

Accounting report entries include contributor_name for capital postings. Historical entries without attribution remain null. Capital batching is currently a tenant web workflow.
