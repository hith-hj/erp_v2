<?php

declare(strict_types=1);

return [
    'title' => 'Operational database settings',
    'label' => 'Driver for new operational databases',
    'primary' => 'Primary database driver',
    'help' => 'Applies to new operational databases only. Existing databases retain their current driver and records. Changing this setting does not migrate data.',
    'saved' => 'Operational database driver updated. Existing databases are unchanged.',
    'new_database' => 'New databases use :driver, as configured on the tenant. Change it in the tenant settings.',
    'migration' => 'Migration',
    'migrate' => 'Migrate to MySQL',
    'migration_confirm' => 'Migrate :name to MySQL? This database will be unavailable during transfer. Records and access grants will be preserved. The old SQLite file will be retained.',
    'migration_queued' => 'Migration queued. Refresh this page to check its progress.',
    'migration_pending' => 'A migration is already pending for this database.',
    'migration_unavailable' => 'Set the tenant operational driver to MySQL and select an available SQLite operational database.',
    'migration_set_driver' => 'Set the tenant driver to MySQL to migrate.',
    'migration_help' => 'Migrations run in the background. The database is unavailable during transfer; records and access grants are preserved. Refresh to check progress.',
    'migration_status_queued' => 'Queued',
    'migration_status_running' => 'Migrating',
    'migration_status_completed' => 'Migrated',
    'migration_status_failed' => 'Failed',
    'migration_status_recovery_required' => 'Recovery required',
    'migration_failed_help' => 'Migration failed. Review the platform migration record before retrying.',
    'migration_recovery_required_help' => 'Migration was interrupted. Recover it with the platform migration command before retrying.',
];
