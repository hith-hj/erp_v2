<?php

declare(strict_types=1);

return [
    'help_center' => 'Help center',
    'title' => 'User manual',
    'description' => 'Learn the daily workflows in your workspace. Available menus and actions depend on your permissions and database access. This guide is available even before a database is selected.',
    'search' => 'Search the guide',
    'clear' => 'Clear',
    'contents' => 'In this guide',
    'empty' => 'No matching topics. Try a module name or clear the search.',
    'sections' => [
        'apps-setup' => [
            'title' => 'Set up the Admin, Sales and Customers apps',
            'intro' => 'App access depends on the tenant’s app grant, the user’s permissions and access to the selected operational database.',
            'steps' => [
                'Ask your central administrator to enable the apps you need under Tenants → your tenant → App access. Each app is enabled separately.',
                'In the tenant workspace, select the operational database and grant app users access to it. Use a tenant admin account for the Admin app and give Sales users permission to create sale documents.',
                'For each Customers app user, open Users → select the user → Customers app. Link the user to an active customer in the selected operational database.',
                'Open Dashboard → App setup and scan the QR for your app. The app verifies the tenant and app type before sign-in. For an API trial before the mobile client is available, use the matching Postman collection supplied by your administrator.',
                'Sign in with your own tenant account. Sign in again when your session expires. If the QR is missing, check the app grant. If access is denied, ask your administrator to check your role, database access and customer link where applicable.',
            ],
        ],
        'apps-ordering' => [
            'title' => 'Publish customer products and process app orders',
            'intro' => 'Sales and Customers submissions appear as sale drafts in the web workspace. The Admin app supports read-only access to available records and reports.',
            'steps' => [
                'Set an active default inventory and a default currency in the selected operational database. Open each material and configure its default unit and any extra units customers can order.',
                'Open Materials → select a material → Customer prices. Enter a price per orderable unit in the default currency. Clear a price to remove that unit from the catalogue. Staff need Customer prices → Edit to change prices and Materials → View to navigate to the tab.',
                'In Customers, search the catalogue, choose a product and unit, enter the quantity and submit. The system applies the linked buyer, default inventory, default currency and the current catalogue price. If the default currency changes, set prices in the new currency.',
                'In Sales, choose the customer, inventory and currency, then enter the materials, units, quantities and prices. Sales and Customers users can reopen the sale documents they created.',
                'In the web workspace, open Purchases and sales, select the draft, review the details and save it to post the sale. Use the web workflow for approvals, payments and returns. If an app submission times out, check the document list or retry the existing submission to avoid creating a second draft.',
            ],
        ],
        'getting-started' => [
            'title' => 'Start with your workspace',
            'intro' => 'Business records belong to an operational database. Always check the selected database before entering data.',
            'steps' => [
                'Open Dashboard to see your accessible databases and current operational database. Ask your administrator for access if none are available.',
                'Use Choose operational database to open a database you are allowed to access. Check its name before creating or posting records.',
                'Use the system tree to browse modules or type a name or reference to find records. Open a result to view it; results follow your permissions.',
                'Collapse dashboard sections you do not need. Use the language and theme controls to choose your preferred display.',
            ],
        ],
        'setup' => [
            'title' => 'Prepare currencies, units and partners',
            'intro' => 'Set up the reference cards before creating stock, cash or trade documents.',
            'steps' => [
                'Under Cards, review currencies and units. Set the default currency and exchange rates using their separate actions if you have permission.',
                'Create partners and assign the appropriate customer or vendor type. One partner can hold both roles.',
                'Create a material, choose its type and optional parent, then configure its units and conversion factors. Check conversions before recording stock; existing conversion factors and defaults cannot be rewritten.',
                'Create inventories and cashiers. Each cashier belongs to a currency. Default selection is a separate permission from creating or editing a card.',
            ],
        ],
        'inventory' => [
            'title' => 'Receive, withdraw and transfer stock',
            'intro' => 'Stock changes through recorded movements, rather than by editing a balance.',
            'steps' => [
                'Open Inventories and choose a warehouse to review its materials and balances. An assignment starts at zero and does not receive stock by itself.',
                'Open the stock entry form, select receipt, withdrawal or transfer, then enter the material, configured unit, quantity and reason. For a transfer, select different source and destination inventories.',
                'Review the quantity and unit before posting. Withdrawals and transfers cannot leave negative stock; inactive materials or inventories cannot receive new operations.',
                'To correct a posted movement, use Reverse with a reason and the required permission. A reversal keeps the original history and may be rejected if it would leave negative stock.',
            ],
        ],
        'trade' => [
            'title' => 'Create purchases and sales',
            'intro' => 'A draft is editable and does not move stock. Saving posts its stock effects and creates its bill.',
            'steps' => [
                'Open Purchases and sales, create a document and choose purchase or sale. Your role may allow only one kind. Select the partner, inventory and currency.',
                'Add material lines with units, quantities and prices. Review the totals, reference and notes while the document is still a draft.',
                'Use Save when ready to post: purchases receive stock and sales withdraw stock. Keep the original draft if details still need editing.',
                'Check and Audit are separate authorized steps after saving. Creating, saving, checking, auditing and paying require their own permissions.',
                'Once saved, use the available linked correction or return workflow rather than editing posted lines. Only drafts can be archived.',
            ],
        ],
        'payments' => [
            'title' => 'Settle bills, returns and partner balances',
            'intro' => 'Bill payments, partner cash and general cashier postings are different workflows. Choose the one that matches the transaction.',
            'steps' => [
                'Open a saved trade document to review its bill and outstanding amount. Use Pay to record a bill settlement against a cashier.',
                'For different currencies, review the proposed exchange rate and both amounts. The accepted rate is stored with the payment; later rate changes do not recalculate it.',
                'Use Return for eligible quantities on the original document. Returns reduce unpaid outstanding first; excess paid amounts can remain as credit or be refunded.',
                'Apply retained credit only to an eligible bill for the same partner, transaction role and currency. Use Refund when money is actually returned.',
                'Use the partner finance workspace to review balances and record partner cash that is separate from a bill settlement. Check linked history before posting another transaction.',
            ],
        ],
        'accounting' => [
            'title' => 'Manage cash and accounting',
            'intro' => 'Cash postings keep a traceable history. Material cost accounts classify material costs; they are not a general chart of accounts.',
            'steps' => [
                'Open a cashier to review its balance and cash history. Use the relevant deposit, withdrawal or transfer action for general cash movements.',
                'For accounting entries, select the appropriate operation and references in Accounting. Review currency and amounts before posting.',
                'Review Cash ledger for recorded cash activity. Correct mistakes through the authorized reversal workflow, keeping the original posting visible.',
                'Use Financial position to create a report for a cutoff date. A saved report is a snapshot; create a new report to reflect later changes.',
            ],
        ],
        'manufacturing' => [
            'title' => 'Work with recipes and production',
            'intro' => 'Recipes and production drafts retain snapshots so later changes do not rewrite production history.',
            'steps' => [
                'Open Manufacturing and create a recipe for the output material, unit and quantity. Add component quantities and the required cost inputs.',
                'Create a new recipe revision when the recipe changes. Existing recipe revisions cannot be edited or restored after archiving.',
                'Create a production draft using the intended recipe, inventory, quantity and currency. Review the captured inputs and costs before posting.',
                'Post production to consume components and receive output. Insufficient component stock blocks posting. Correct posted production through its reversal action; create a new draft if a draft was archived.',
            ],
        ],
        'reports' => [
            'title' => 'Search, reports and exports',
            'intro' => 'Filters help you narrow records. Export permission is separate from permission to view a module.',
            'steps' => [
                'Use each list’s search and filters to narrow records before opening details or exporting.',
                'Open Material statistics to review purchase and sale quantities and amounts for the chosen filters. These figures are not profit or current stock balances.',
                'Keep currency totals separate when reviewing trade statistics. Different currency amounts should not be added together without an explicit conversion.',
                'Where available, export CSV for spreadsheet work or use the print view and your browser’s Save as PDF option. Review filters and the selected database first.',
                'In the print dialog, choose Save as PDF and review the preview before saving. Printing includes the current page and its loaded tabs and collapsed details; it does not fetch other pages. The printed header records the workspace, database, filters and generation time.',
            ],
        ],
        'administration' => [
            'title' => 'Users, roles and database access',
            'intro' => 'The tenant administrator manages users and roles. Business permissions and explicit database grants are both required.',
            'steps' => [
                'Ask the administrator for the module action and database access you need. A visible module does not imply permission to approve, pay, export or restore.',
                'Administrators can use starter roles or delegate individual permissions. Sales and purchases permissions can be granted separately. Only one active tenant administrator is allowed.',
                'Database managers can provision databases and manage access within their permissions and plan limits. Activating a default database changes the tenant-wide default.',
                'Only the administrator can archive or restore an operational database. A default database must first be deactivated or replaced. Restoring a database does not automatically select it; permanent database deletion is unavailable.',
            ],
        ],
        'recovery' => [
            'title' => 'Archive, restore and resolve common problems',
            'intro' => 'Archiving keeps history. It is different from changing an active or inactive flag.',
            'steps' => [
                'Administrators can open Recycle bin, choose a module and search archived records in the selected database. Restore related parent cards first when requested.',
                'Restoration keeps a card’s original active or inactive state. Recoverable cards and inventory assignments can be restored; archived trade drafts, recipes, production snapshots and saved reports remain history only.',
                'If a record changed since you opened it, reload the page and review the latest values before submitting again.',
                'If an action is missing or access is denied, check your role and database grant with the administrator. If writes are unavailable, ask them to check subscription status and plan limits.',
                'If stock or cash is insufficient, review the source balance and transaction direction. Use a valid receipt or deposit workflow instead of changing a recorded balance directly.',
            ],
        ],
    ],
];
