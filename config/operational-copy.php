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
        'trade_documents' => ['label' => 'Trade documents', 'requires' => ['partners', 'inventories', 'currencies'], 'with' => ['trade_lines', 'trade_bills', 'trade_returns', 'trade_return_lines', 'trade_settlements', 'trade_credit_applications', 'trade_settlement_reversals']],
        'trade_lines' => ['label' => 'Trade lines', 'requires' => ['trade_documents', 'materials', 'units', 'stock_movements']],
        'trade_bills' => ['label' => 'Trade bills', 'requires' => ['trade_documents']],
        'trade_returns' => ['label' => 'Trade returns', 'requires' => ['trade_documents']],
        'trade_return_lines' => ['label' => 'Trade return lines', 'requires' => ['trade_returns', 'trade_lines', 'stock_movements']],
        'trade_settlements' => ['label' => 'Trade settlements', 'requires' => ['trade_bills', 'trade_returns', 'cash_postings', 'currencies']],
        'trade_credit_applications' => ['label' => 'Trade credit applications', 'requires' => ['trade_returns', 'trade_bills']],
        'trade_settlement_reversals' => ['label' => 'Trade settlement reversals', 'requires' => ['trade_settlements', 'cash_postings']],
        'cashiers' => ['label' => 'Cashiers', 'requires' => ['currencies'], 'with' => ['cash_postings', 'trade_documents']],
        'cash_postings' => ['label' => 'Cash postings', 'requires' => ['cashiers', 'currencies']],
        'inventories' => ['label' => 'Inventories', 'requires' => [], 'with' => ['stock_balances', 'stock_movements', 'trade_documents']],
        'stock_balances' => ['label' => 'Stock balances', 'requires' => ['inventories', 'materials'], 'with' => ['stock_movements']],
        'stock_movements' => ['label' => 'Stock movements', 'requires' => ['inventories', 'materials', 'units']],
    ],
];
