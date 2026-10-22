<?php

declare(strict_types=1);

return [
    // Register business tables deliberately. `requires` includes physical foreign
    // keys and logical dependencies within the operational database only.
    // Optional `with` lists companion tables required for complete aggregates.
    'tables' => [
        'materials' => ['label' => 'Materials', 'requires' => []],
    ],
];
