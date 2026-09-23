<?php

declare(strict_types=1);

namespace Database\Seeders\Operational;

use App\Models\Operational\Material;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

final class MaterialSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Sample materials for a freshly provisioned operational database
     * (Step 6.3). Runs on the `operational` connection via the Material model
     * and is idempotent so it can be re-run safely.
     *
     * @var array<int, array{name: string, description: string}>
     */
    private const SAMPLES = [
        ['name' => 'Steel Plate', 'description' => 'Hot-rolled steel plate, 5 mm'],
        ['name' => 'Aluminium Sheet', 'description' => 'Anodised aluminium sheet, 2 mm'],
        ['name' => 'Copper Wire', 'description' => 'Bare copper wire, 1.5 mm²'],
    ];

    public function run(): void
    {
        foreach (self::SAMPLES as $sample) {
            Material::firstOrCreate(
                ['name' => $sample['name']],
                ['description' => $sample['description']],
            );
        }
    }
}
