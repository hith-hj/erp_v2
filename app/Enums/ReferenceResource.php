<?php

declare(strict_types=1);

namespace App\Enums;

use App\Models\Operational\AccountType;
use App\Models\Operational\Currency;
use App\Models\Operational\Expense;
use App\Models\Operational\Partner;
use App\Models\Operational\PartnerType;
use App\Models\Operational\Unit;

enum ReferenceResource: string
{
    case CURRENCIES = 'currencies';
    case UNITS = 'units';
    case PARTNERS = 'partners';
    case PARTNER_TYPES = 'partner-types';
    case ACCOUNT_TYPES = 'account-types';
    case EXPENSES = 'expenses';

    public function hasCode(): bool
    {
        return ! in_array($this, [self::ACCOUNT_TYPES, self::EXPENSES], true);
    }

    public function model(): string
    {
        return match ($this) {
            self::CURRENCIES => Currency::class,
            self::UNITS => Unit::class,
            self::PARTNERS => Partner::class,
            self::PARTNER_TYPES => PartnerType::class,
            self::ACCOUNT_TYPES => AccountType::class,
            self::EXPENSES => Expense::class,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::CURRENCIES => __('Currencies'),
            self::UNITS => __('Units'),
            self::PARTNERS => __('Partners'),
            self::PARTNER_TYPES => __('Partner types'),
            self::ACCOUNT_TYPES => __('Account types'),
            self::EXPENSES => __('Expenses'),
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::CURRENCIES => 'currency-exchange',
            self::UNITS => 'rulers',
            self::PARTNERS => 'people',
            self::PARTNER_TYPES => 'tags',
            self::ACCOUNT_TYPES => 'journal-text',
            self::EXPENSES => 'receipt',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::CURRENCIES => __('Manage currencies, exchange rates, and your default currency.'),
            self::UNITS => __('Define consistent units of measure for your inventory.'),
            self::PARTNERS => __('Keep partner identities, roles, and contact details together.'),
            self::PARTNER_TYPES => __('Organize partners with reusable roles such as customer and vendor.'),
            self::ACCOUNT_TYPES => __('Maintain the classifications used to organize your accounts.'),
            self::EXPENSES => __('Manage expense categories for accounting and cost allocations.'),
        };
    }
}
