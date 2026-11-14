<?php

declare(strict_types=1);

namespace Database\Seeders\Operational;

use App\Models\Operational\PartnerType;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

final class ReferenceDataSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        foreach (['CUSTOMER' => 'Customer', 'VENDOR' => 'Vendor'] as $code => $name) {
            // Do not restore deliberately archived types or overwrite local labels.
            PartnerType::withTrashed()->firstOrCreate(['code' => $code], ['name' => $name]);
        }
    }
}
