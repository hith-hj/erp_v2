<?php

declare(strict_types=1);

namespace App\Enums;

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
    case EXPENSES = 'expenses';
    case MATERIAL_BOOKS = 'material-books';

    public function hasCode(): bool
    {
        return ! in_array($this, [self::EXPENSES, self::MATERIAL_BOOKS], true);
    }

    public function model(): string
    {
        return match ($this) {
            self::CURRENCIES => Currency::class,
            self::UNITS => Unit::class,
            self::PARTNERS => Partner::class,
            self::PARTNER_TYPES => PartnerType::class,
            self::EXPENSES => Expense::class,
            self::MATERIAL_BOOKS => \App\Models\Operational\MaterialBook::class,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::CURRENCIES => __('Currencies'),
            self::UNITS => __('Units'),
            self::PARTNERS => __('Partners'),
            self::PARTNER_TYPES => __('Partner types'),
            self::EXPENSES => __('Expenses'),
            self::MATERIAL_BOOKS => __('Material books'),
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::CURRENCIES => 'currency-exchange',
            self::UNITS => 'rulers',
            self::PARTNERS => 'people',
            self::PARTNER_TYPES => 'tags',
            self::EXPENSES => 'receipt',
            self::MATERIAL_BOOKS => 'journals',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::CURRENCIES => __('Manage currencies, exchange rates, and your default currency.'),
            self::UNITS => __('Define consistent units of measure for your inventory.'),
            self::PARTNERS => __('Keep partner identities, roles, and contact details together.'),
            self::PARTNER_TYPES => __('Organize partners with reusable roles such as customer and vendor.'),
            self::EXPENSES => __('Manage expense categories for accounting and cost allocations.'),
            self::MATERIAL_BOOKS => __('Group materials into multiple books.'),
        };
    }
}
