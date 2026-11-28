<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\Central\User;
use Illuminate\Http\Request;
use Illuminate\Support\ServiceProvider;
use Laravel\Telescope\EntryType;
use Laravel\Telescope\IncomingEntry;
use Laravel\Telescope\Telescope;

final class TelescopeServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        config(['telescope.domain' => central_host()]);
    }

    public function boot(): void
    {
        Telescope::auth(fn (Request $request): bool => is_central_host($request->getHost())
            && $request->user('central') instanceof User);

        if (! config('telescope.enabled')) {
            return;
        }

        Telescope::filter(function (IncomingEntry $entry): bool {
            if ($entry->type === EntryType::REQUEST) {
                // Keep request metadata without storing credentials, session data, or ERP records.
                $entry->content['uri'] = explode('?', $entry->content['uri'], 2)[0];
                foreach (['headers', 'payload', 'session', 'response_headers', 'response'] as $field) {
                    $entry->content[$field] = [];
                }
            }

            if ($entry->type === EntryType::JOB) {
                $entry->content['data'] = [];
            }

            return true;
        });
    }
}
