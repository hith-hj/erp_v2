<?php

declare(strict_types=1);

return [
    'archive_help' => 'Archived databases retain their records, access grants, storage usage and plan slot. Restore the database before activating it again.',
    'intro' => 'Database information and workspace controls.',
    'summary' => 'Database summary',
    'created' => 'Created',
    'rows' => 'Rows',
    'active' => 'Active workspace default',
    'available' => 'Available, not selected',
    'archived' => 'Archived',
    'default_help' => 'The default database is used across all tenant sessions. Deactivation keeps its records intact and pauses access to business screens until you reactivate it or activate a different database. To archive the current default, deactivate it or activate another database first.',
    'deactivate' => 'Deactivate',
    'activate' => 'Set as default and activate',
    'archive' => 'Archive database',
    'restore' => 'Restore database',
    'download' => 'Download SQLite database',
    'download_help' => 'Downloads a complete, consistent SQLite file with all operational tables, indexes and records, including archived records. Users, passwords, access grants and the audit log are stored separately in the tenant primary database. Automatic upload or restore is not available.',
    'sqlite_only' => 'File downloads are available for SQLite databases only. Existing MySQL databases must be migrated separately.',
    'deactivate_confirm' => 'Deactivate this database for the entire workspace? Business screens will be unavailable until a database is activated.',
    'archive_confirm' => 'Archive this database? Records are retained, but users cannot work in it. Only an administrator can restore it.',
    'archive_default_blocked' => 'Deactivate this database or activate another database before archiving it.',
    'not_active' => 'This database is no longer the active workspace database.',
    'updated' => 'Database updated.',
    'unavailable' => 'Live statistics are temporarily unavailable. The last recorded size is shown. You can still change the workspace selection.',
    'list_help' => 'Open a database to see its summary and available actions. Activation changes the default for the entire workspace. Administrators can also see archived databases granted to them.',
    'details' => 'View details',
];
