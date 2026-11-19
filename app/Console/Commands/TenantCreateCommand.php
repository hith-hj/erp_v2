<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Tenants\ProvisionTenant;
use App\DTO\CreateTenantDTO;
use App\Enums\DatabaseDriver;
use App\Models\Central\Plan;
use Illuminate\Console\Command;
use Throwable;

/**
 * Provision a new tenant from the command line (Step 13.1 / Spec §21).
 *
 * Wraps the exact same pipeline the central UI uses (`ProvisionTenant` →
 * `CreateTenant` + `DatabaseProvisioner`), so a CLI-provisioned tenant is
 * indistinguishable from a UI-provisioned one.
 */
final class TenantCreateCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'tenant:create
        {--name= : Human readable tenant name}
        {--domain= : Primary domain (e.g. acme.localhost)}
        {--admin-email= : Email address of the tenant admin}
        {--admin-password= : Password for the tenant admin (min. 8 characters)}
        {--plan= : Plan ULID to assign (defaults to the system-default plan)}
        {--term-starts= : Subscription start date, YYYY-MM-DD (default: today)}
        {--term-ends= : Subscription end date, YYYY-MM-DD (default: perpetual)}
        {--driver=sqlite : Primary database driver}
        {--operational-driver=sqlite : Driver for new operational databases}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Provision a new tenant with its primary and default operational database';

    public function handle(ProvisionTenant $provision): int
    {
        $driver = (string) $this->option('driver');

        if (DatabaseDriver::tryFrom($driver) === null) {
            $this->error('Unsupported driver ['.$driver.']. Use sqlite or mysql.');

            return self::INVALID;
        }

        $planId = $this->resolvePlanId();

        if ($planId === null) {
            return self::INVALID;
        }

        $dto = new CreateTenantDTO(
            tenantName: (string) $this->option('name'),
            domain: normalize_host((string) $this->option('domain')),
            adminEmail: (string) $this->option('admin-email'),
            adminPassword: (string) $this->option('admin-password'),
            planId: $planId,
            primaryDriver: $driver,
            operationalDriver: (string) $this->option('operational-driver'),
            // The same term the central form accepts, so a tenant created from
            // a shell is not a second-class one.
            planStartsAt: $this->optionalDate('term-starts'),
            planEndsAt: $this->optionalDate('term-ends'),
        );

        if (! $dto->isValid()) {
            foreach ($dto->errors() as $error) {
                $this->error($error);
            }

            return self::INVALID;
        }

        try {
            $tenant = $provision->handle($dto);
        } catch (Throwable $e) {
            $this->error('Provisioning failed: '.$e->getMessage());

            return self::FAILURE;
        }

        $domain = $tenant->domains()->where('is_primary', true)->value('domain');

        $this->info('Provisioned tenant ['.$tenant->id.'] '.$tenant->name.' — status: '.$tenant->status->value);
        $this->line('URL: http://'.$domain);

        return self::SUCCESS;
    }

    /**
     * Resolve the requested plan, defaulting to the seeded system plan.
     */
    /**
     * An optional `--option` read as a `Y-m-d` date, or null when it was not
     * passed.
     *
     * An omitted option and an empty one mean the same thing here — "no bound"
     * — so this returns null rather than an empty string the DTO would have to
     * re-interpret.
     */
    private function optionalDate(string $option): ?string
    {
        $value = $this->option($option);

        return is_string($value) && mb_trim($value) !== '' ? mb_trim($value) : null;
    }

    private function resolvePlanId(): ?string
    {
        $planId = $this->option('plan');

        if (is_string($planId) && $planId !== '') {
            return Plan::query()->find($planId)?->id ?? $this->planError($planId);
        }

        $systemDefault = Plan::query()->systemDefault()->first();

        if ($systemDefault === null) {
            $this->error('No system-default plan found. Run `db:seed` or pass --plan=<ulid>.');

            return null;
        }

        return (string) $systemDefault->id;
    }

    private function planError(string $planId): ?string
    {
        $this->error('Plan ['.$planId.'] does not exist.');

        return null;
    }
}
