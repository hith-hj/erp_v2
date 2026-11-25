<?php

declare(strict_types=1);

return [
    // Register business tables deliberately. `requires` includes physical foreign
    // keys and logical dependencies within the operational database only.
    // Optional `with` lists companion tables required for complete aggregates.
    'tables' => [
        'currencies' => ['label' => 'Currencies', 'requires' => []],
        'units' => ['label' => 'Units', 'requires' => []],
        'expenses' => ['label' => 'Expenses', 'requires' => []],
        'capitals' => ['label' => 'Capital', 'requires' => [], 'with' => ['accounting_entries']],
        'accounting_entries' => ['label' => 'Accounting entries', 'requires' => ['expenses', 'materials', 'capitals', 'currencies', 'cash_postings']],
        'budget_reports' => ['label' => 'Financial position reports', 'requires' => ['currencies']],
        'partner_types' => ['label' => 'Partner types', 'requires' => []],
        'partners' => ['label' => 'Partners', 'requires' => [], 'with' => ['partner_details', 'partner_partner_type', 'partner_cash_entries']],
        'partner_details' => ['label' => 'Partner details', 'requires' => ['partners']],
        'partner_cash_entries' => ['label' => 'Partner cash entries', 'requires' => ['partners', 'currencies', 'cash_postings']],
        'partner_partner_type' => ['label' => 'Partner classifications', 'requires' => ['partners', 'partner_types']],
        'material_books' => ['label' => 'Material books', 'requires' => [], 'with' => ['material_book_material']],
        'material_book_material' => ['label' => 'Material book memberships', 'requires' => ['material_books', 'materials']],
        'material_price_cards' => ['label' => 'Price cards', 'requires' => ['materials', 'material_units', 'currencies', 'units']],
        'materials' => ['label' => 'Materials', 'requires' => [], 'with' => ['material_units', 'material_book_material', 'material_price_cards']],
        'material_units' => ['label' => 'Material unit conversions', 'requires' => ['materials', 'units', 'currencies']],
        'manufacturing_recipes' => ['label' => 'Manufacturing recipes', 'requires' => ['materials', 'units'], 'with' => ['manufacturing_components']],
        'manufacturing_components' => ['label' => 'Recipe components', 'requires' => ['manufacturing_recipes', 'materials', 'material_units', 'inventories', 'units', 'currencies']],
        'production_runs' => ['label' => 'Production runs', 'requires' => ['manufacturing_recipes', 'inventories', 'currencies'], 'with' => ['production_lines']],
        'production_lines' => ['label' => 'Production snapshots', 'requires' => ['production_runs', 'materials', 'material_units', 'inventories', 'units', 'currencies', 'stock_movements']],
        'customer_requests' => ['label' => 'Customer requests', 'requires' => ['partners', 'inventories', 'trade_documents'], 'with' => ['customer_request_lines']],
        'customer_request_lines' => ['label' => 'Customer request lines', 'requires' => ['customer_requests', 'materials', 'units']],
        'trade_documents' => ['label' => 'Trade documents', 'requires' => ['partners', 'inventories', 'currencies'], 'with' => ['customer_requests', 'trade_lines', 'trade_bills', 'trade_returns', 'trade_return_lines', 'trade_settlements', 'trade_credit_applications', 'trade_settlement_reversals']],
        'trade_lines' => ['label' => 'Trade lines', 'requires' => ['trade_documents', 'materials', 'units', 'stock_movements']],
        'trade_bills' => ['label' => 'Trade bills', 'requires' => ['trade_documents']],
        'trade_returns' => ['label' => 'Trade returns', 'requires' => ['trade_documents']],
        'trade_return_lines' => ['label' => 'Trade return lines', 'requires' => ['trade_returns', 'trade_lines', 'stock_movements']],
        'trade_settlements' => ['label' => 'Trade settlements', 'requires' => ['trade_bills', 'trade_returns', 'cash_postings', 'currencies']],
        'trade_credit_applications' => ['label' => 'Trade credit applications', 'requires' => ['trade_returns', 'trade_bills']],
        'trade_settlement_reversals' => ['label' => 'Trade settlement reversals', 'requires' => ['trade_settlements', 'cash_postings']],
        'cashiers' => ['label' => 'Cashiers', 'requires' => ['currencies'], 'with' => ['cash_postings', 'trade_documents', 'accounting_entries']],
        'cash_postings' => ['label' => 'Cash postings', 'requires' => ['cashiers', 'currencies'], 'with' => ['partner_cash_entries']],
        'inventories' => ['label' => 'Inventories', 'requires' => [], 'with' => ['stock_balances', 'stock_movements', 'trade_documents', 'production_runs']],
        'stock_balances' => ['label' => 'Stock balances', 'requires' => ['inventories', 'materials'], 'with' => ['stock_movements']],
        'stock_movements' => ['label' => 'Stock movements', 'requires' => ['inventories', 'materials', 'units']],
    ],
];
