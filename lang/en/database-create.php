<?php

declare(strict_types=1);

return [
    'title' => 'Create database',
    'intro' => 'Set up a separate workspace for your business records.',
    'details' => '1. Database details',
    'name' => 'Database name',
    'example' => 'For example: Main branch or Financial year 2027',
    'name_help' => 'Choose a name you can recognize later. Leave it blank to use an automatic name.',
    'default' => 'Use this as the active workspace database',
    'default_help' => 'This changes the active database for the entire tenant, across all sessions.',
    'content' => '2. Starting data',
    'start_with' => 'How would you like to start?',
    'empty' => 'Start empty',
    'include' => 'Copy selected data',
    'exclude' => 'Copy everything except selected data',
    'source' => 'Copy data from',
    'copy_help' => 'Copying creates independent records. Changes in either database will not update the other.',
    'access' => '3. Who can access this database?',
    'access_help' => 'By default, only you receive access. Expand these options to include other users.',
    'submit' => 'Create database',
];
