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
        /**
         * The subscription's term, as `Y-m-d` strings.
         *
         * Null starts the term now; a null end is perpetual. Kept as strings so
         * this stays a plain carrier — the action layer owns parsing, so a bad
         * date is reported once, in one place, for both the UI and the CLI.
         */
        public readonly ?string $planStartsAt = null,
        public readonly ?string $planEndsAt = null,
        /**
         * Negotiated departures from the plan, applied to this tenant only.
         *
         * @param  array<string, int|float>  $planOverrides
         * @param  array<string, bool>  $planFeatureOverrides
         */
        public readonly array $planOverrides = [],
        public readonly array $planFeatureOverrides = [],
    ) {}

    /**
     * Basic validity checks that don't require a database round-trip.
     *
     * @return array<string, string> map of field name → error message
     */
    public function errors(): array
    {
        $errors = [];

        foreach (['primaryDriver', 'operationalDriver'] as $field) {
            if (\App\Enums\DatabaseDriver::tryFrom($this->{$field}) === null) {
                $errors[$field] = 'Choose sqlite or mysql.';
            }
        }

        if (mb_trim($this->tenantName) === '') {
            $errors['tenantName'] = 'Tenant name is required.';
        }

        if (! filter_var($this->adminEmail, FILTER_VALIDATE_EMAIL)) {
            $errors['adminEmail'] = 'Admin email must be a valid email address.';
        }

        if (mb_strlen($this->adminPassword) < 8) {
            $errors['adminPassword'] = 'Admin password must be at least 8 characters.';
        }

        if (mb_trim($this->domain) === '') {
            $errors['domain'] = 'Domain is required.';
        }

        // A term that ends before it starts is the kind of thing that otherwise
        // surfaces weeks later as a tenant that "never expires".
        if ($this->planStartsAt !== null
            && $this->planEndsAt !== null
            && $this->planEndsAt < $this->planStartsAt) {
            $errors['planEndsAt'] = 'The plan term cannot end before it starts.';
        }

        return $errors;
    }

    public function isValid(): bool
    {
        return $this->errors() === [];
    }
}
