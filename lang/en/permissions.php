<?php

declare(strict_types=1);

return [
    'document_kinds' => ['sale' => 'Sales documents', 'purchase' => 'Purchase documents'],
    'help' => 'Choose the actions this role can perform for each resource. Leave actions unchecked to withhold access. Only the administrator may have all permissions. User exports also require administrator access.',
    'wildcard_help' => 'Grants every action for this resource, including actions added in the future. Individual selections are unnecessary while this is checked. Uncheck it to grant only specific actions.',
    'resources' => [
        'customer-orders' => 'Customer requests',
        'feedback' => 'Bug reports and suggestions',
        'account-types' => 'Account types', 'accounting' => 'Accounting and capital', 'accounts' => 'Material cost accounts',
        'budgets' => 'Position reports', 'cash-postings' => 'Cash movements', 'cashiers' => 'Cashiers',
        'currencies' => 'Currencies', 'databases' => 'Databases', 'documents' => 'Purchases and sales',
        'expenses' => 'Expense categories', 'inventories' => 'Inventories', 'ledgers' => 'Cash ledgers',
        'manufacturing' => 'Manufacturing', 'material-reports' => 'Material trade statistics', 'materials' => 'Materials',
        'material-prices' => 'Material price cards', 'material-books' => 'Material books',
        'partner-finance' => 'Partner finance', 'partner-types' => 'Partner types', 'partners' => 'Partners',
        'settings' => 'Workspace settings', 'stock' => 'Stock movements', 'units' => 'Units', 'users' => 'Users',
    ],
    'actions' => [
        'review' => 'Review and approve customer requests',
        '*' => 'All actions (including future actions)', 'view' => 'View', 'create' => 'Create', 'update' => 'Edit',
        'delete' => 'Archive / delete', 'export' => 'Export CSV', 'allocate' => 'Allocate expenses',
        'pay' => 'Make payments', 'receive' => 'Receive payments', 'contribute' => 'Contribute capital',
        'withdraw' => 'Withdraw capital', 'reverse' => 'Reverse postings', 'update-capital' => 'Edit capital details',
        'create-recipe' => 'Create recipes', 'delete-recipe' => 'Archive recipes', 'post' => 'Post production',
        'save' => 'Save and post documents', 'check' => 'Check documents', 'audit' => 'Audit documents',
        'return' => 'Record returns', 'refund' => 'Issue refunds', 'apply-credit' => 'Apply retained credit',
        'correct' => 'Correct documents', 'set-default' => 'Set as default', 'deposit' => 'Deposit cash',
        'withdrawal' => 'Withdraw', 'transfer' => 'Transfer', 'assign' => 'Assign materials',
        'receipt' => 'Receive stock', 'change-rate' => 'Change exchange rates', 'copy' => 'Copy databases',
        'select' => 'Change workspace database', 'manage-access' => 'Manage database access',
    ],
];
