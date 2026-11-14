<?php

declare(strict_types=1);

return [
    // Register business tables deliberately. `requires` includes physical foreign
    // keys and logical dependencies within the operational database only.
    // Optional `with` lists companion tables required for complete aggregates.
    'tables' => [
        'currencies' => ['label' => 'Currencies', 'requires' => []],
        'units' => ['label' => 'Units', 'requires' => []],
        'account_types' => ['label' => 'Account types', 'requires' => []],
        'partner_types' => ['label' => 'Partner types', 'requires' => []],
        'partners' => ['label' => 'Partners', 'requires' => [], 'with' => ['partner_details', 'partner_partner_type']],
        'partner_details' => ['label' => 'Partner details', 'requires' => ['partners']],
        'partner_partner_type' => ['label' => 'Partner classifications', 'requires' => ['partners', 'partner_types']],
        'materials' => ['label' => 'Materials', 'requires' => [], 'with' => ['material_units']],
        'material_units' => ['label' => 'Material unit conversions', 'requires' => ['materials', 'units']],
        'accounts' => ['label' => 'Material cost accounts', 'requires' => ['materials', 'account_types']],
        'cashiers' => ['label' => 'Cashiers', 'requires' => ['currencies'], 'with' => ['cash_postings']],
        'cash_postings' => ['label' => 'Cash postings', 'requires' => ['cashiers', 'currencies']],
        'inventories' => ['label' => 'Inventories', 'requires' => [], 'with' => ['stock_balances', 'stock_movements']],
        'stock_balances' => ['label' => 'Stock balances', 'requires' => ['inventories', 'materials'], 'with' => ['stock_movements']],
        'stock_movements' => ['label' => 'Stock movements', 'requires' => ['inventories', 'materials', 'units']],
    ],
];
