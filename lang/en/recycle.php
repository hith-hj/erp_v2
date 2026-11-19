<?php

declare(strict_types=1);

return [
    'title' => 'Recycle bin',
    'description' => 'Review archived records in the selected operational database. Restore dependencies first; restoring preserves the original active or inactive state.',
    'module' => 'Module',
    'archived' => 'Archived at',
    'restored' => 'Record restored.',
    'confirm' => 'Restore this record?',
    'dependencies' => 'Restore the related parent, material, account type, currency or inventory first.',
    'immutable' => 'Archived documents, recipe revisions, production snapshots and saved reports remain historical records. Create a new draft, revision or report instead of restoring them.',
    'history' => 'History only',
    'databases' => 'Archived databases are restored from database management.',
];
