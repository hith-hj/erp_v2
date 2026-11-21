<?php

declare(strict_types=1);

// Register capabilities alongside their backend FeatureChecker/middleware checks.
// Shape: 'module.action' => ['name' => 'Label', 'description' => '...'].
return [
    'apps.admin' => ['name' => 'Admin app', 'description' => 'Read tenant data through the Admin app API.'],
    'apps.sales' => ['name' => 'Sales app', 'description' => 'Submit sale drafts through the Sales app API.'],
    'apps.customers' => ['name' => 'Customers app', 'description' => 'Submit sale drafts through the Customers app API.'],
];
