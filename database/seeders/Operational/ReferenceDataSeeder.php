<?php

declare(strict_types=1);

namespace Database\Seeders\Operational;

use App\Models\Operational\Currency;
use App\Models\Operational\PartnerType;
use App\Models\Operational\Unit;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

final class ReferenceDataSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        foreach (['CUSTOMER' => 'Customer', 'VENDOR' => 'Vendor'] as $code => $name) {
            // Do not restore deliberately archived types or overwrite local labels.
            PartnerType::withTrashed()->firstOrCreate(['code' => $code], ['name' => $name]);
        }

        foreach ([
            'PC' => 'Piece', 'BOX' => 'Box',
            'KG' => 'Kilogram', 'G' => 'Gram',
            'TN ' => 'Ton',
            'L' => 'Litre', 'ML' => 'Millilitre',
            'M' => 'Metre', 'CM' => 'Centimetre',
        ] as $code => $name) {
            // Names and codes remain reserved after archival. A local unit may
            // already use the starter name under a different code.
            if (! Unit::withTrashed()->where('code', $code)->orWhere('name', $name)->exists()) {
                Unit::create(['code' => $code, 'name' => $name]);
            }
        }

        // Never mix USD-based starter rates into an existing currency setup,
        // including one whose currencies have deliberately been archived.
        DB::connection('operational')->transaction(function (): void {
            if (Currency::withTrashed()->exists()) {
                return;
            }

            // Approximate starter USD values, not live quotes. Tenants must
            // configure their own rates before use. Source (2026-11-18):
            // https://qasiounnews.com/en/economy (EUR/USD 1.0989, USD/TRY 51.31,
            // USD/SYP 149.75; SYP refers to the new Syrian pound).
            foreach ([
                ['USD', 'US Dollar', '1.00000000'],
                ['EUR', 'Euro', '1.09890000'],
                ['SYP', 'Syrian Pound', '0.00667780'],
                ['TRY', 'Turkish Lira', '0.01948938'],
            ] as [$code, $name, $rate]) {
                $currency = new Currency(['code' => $code, 'name' => $name, 'rate_to_default' => $rate]);
                $currency->default_slot = $code === 'USD' ? 1 : null;
                $currency->save();
            }
        });
    }
}
