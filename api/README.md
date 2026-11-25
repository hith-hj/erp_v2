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

## Customer catalogue and material price cards

Customers see active materials with configured units regardless of whether a price card exists. `GET {api_base_url}/catalogue?search=...` returns `defaults.inventory` and paginated products with unit IDs, names and codes. It returns no unit prices or currency defaults. Customer document creation, detail and list responses omit unit prices, totals, discounts and currency-rate data, including historical documents.

A Customers request supplies `request_key`, material IDs, quantities and optional unit IDs only. The buyer and operational defaults come from the server. Until the separate order workflow is introduced, requests remain stock-neutral sale drafts marked `requires_pricing`; internal placeholder zero amounts are not customer prices and cannot be posted. Administration must edit and explicitly price every line before posting. The editing screen starts those prices blank. Existing retry keys still return the original draft without duplicate records.

Staff manage independent, freely named cards under Materials → material → Price cards. Each card has a price, currency, unit and active state. Viewing requires materials.view and material-prices.view; creating/updating/archiving requires the corresponding material-prices operation. Book management uses material-books permissions and material membership additionally requires materials.update. The admin defaults include both resource wildcards; use tenant:sync-permissions for existing installations.

Sales draft lines accept optional price_card_id. A card must be active and match material, unit and invoice currency; the server uses the card price rather than trusting the supplied price. Without a card, unit_price is required. Invoice prices and conversions remain snapshots, unaffected by later card changes. Old customer unit prices are copied to cards by the stage-four operational migration; old invoice snapshots are never rewritten.

The Admin catalogue currently exposes materials, material units, inventories, balances, stock movements, cashiers, cash postings, recipes, production runs, budgets, currencies, partners, units, partner types, and expense categories. It also offers accounting activity, cash ledger, material statistics, and per-material inventory distribution.

Accounting allocations accept material_id and expense_id directly. Material cost accounts and account-type catalogue endpoints have been removed; no compatibility aliases are provided.

Accounting report entries include contributor_name for capital postings. Historical entries without attribution remain null. Capital batching is currently a tenant web workflow.
