<?php

declare(strict_types=1);

namespace App\Enums;

use App\Models\Primary\User;
use App\Services\Tenancy\CustomerAppAccess;
use Illuminate\Support\Facades\Gate;

enum AppChannel: string
{
    case ADMIN = 'admin';
    case SALES = 'sales';
    case CUSTOMERS = 'customers';

    public static function featureKeys(): array
    {
        return array_map(fn (self $app) => $app->feature(), self::cases());
    }

    public function feature(): string
    {
        return 'apps.'.$this->value;
    }

    public function label(): string
    {
        return match ($this) {
            self::ADMIN => 'Admin app',
            self::SALES => 'Sales app',
            self::CUSTOMERS => 'Customers app',
        };
    }

    public function allowsActor(User $actor): bool
    {
        return match ($this) {
            self::ADMIN => $actor->hasRole('admin'),
            self::SALES => Gate::forUser($actor)->allows('documents.sale.create'),
            self::CUSTOMERS => $this->allowsCustomer($actor),
        };
    }

    private function allowsCustomer(User $actor): bool
    {
        $database = tenant()?->defaultOperationalDatabase();

        return $database !== null && $actor->canAccessDatabase($database)
            && app(CustomerAppAccess::class)->partnerId($actor, $database->id) !== null;
    }
}
