<?php

declare(strict_types=1);

namespace App\DTO;

/**
 * Input data for provisioning a new tenant.
 *
 * All values are validated at the action layer; this DTO is a plain data
 * carrier. ULIDs for plan and (later) tenant are stored as plain strings
 * to keep the contract simple for callers ( artisan commands, controllers ).
 */
final class CreateTenantDTO
{
    public function __construct(
        public readonly string $tenantName,
        public readonly string $domain,
        public readonly string $adminEmail,
        public readonly string $adminPassword,
        public readonly ?string $planId = null,
        public readonly string $primaryDriver = 'sqlite',
        public readonly string $operationalDriver = 'sqlite',
    ) {}

    /**
     * Basic validity checks that don't require a database round-trip.
     *
     * @return array<string, string> map of field name → error message
     */
    public function errors(): array
    {
        $errors = [];

        if (trim($this->tenantName) === '') {
            $errors['tenantName'] = 'Tenant name is required.';
        }

        if (! filter_var($this->adminEmail, FILTER_VALIDATE_EMAIL)) {
            $errors['adminEmail'] = 'Admin email must be a valid email address.';
        }

        if (mb_strlen($this->adminPassword) < 8) {
            $errors['adminPassword'] = 'Admin password must be at least 8 characters.';
        }

        if (trim($this->domain) === '') {
            $errors['domain'] = 'Domain is required.';
        }

        return $errors;
    }

    public function isValid(): bool
    {
        return $this->errors() === [];
    }
}
