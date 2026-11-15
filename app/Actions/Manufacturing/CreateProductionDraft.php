<?php

declare(strict_types=1);

namespace App\Actions\Manufacturing;

use App\Models\Operational\Currency;
use App\Models\Operational\Inventory;
use App\Models\Operational\ManufacturingRecipe;
use App\Models\Operational\Material;
use App\Models\Operational\MaterialUnit;
use App\Models\Operational\ProductionLine;
use App\Models\Operational\ProductionRun;
use App\Models\Primary\User;
use App\Services\Manufacturing\ManufacturingRules;
use App\Services\Tenancy\OperationalAccess;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class CreateProductionDraft
{
    public function handle(User $actor, array $input): ProductionRun
    {
        app(OperationalAccess::class)->authorize($actor, 'manufacturing.create');
        $data = Validator::make($input, ManufacturingRules::draft())->validate();
        $fingerprint = hash('sha256', json_encode([$actor->id, $data], JSON_THROW_ON_ERROR));
        try {
            return ProductionRun::transactional(function () use ($actor, $data, $fingerprint): ProductionRun {
                if ($existing = ProductionRun::withTrashed()->where('request_key', $data['request_key'])->first()) {
                    return $this->retry($existing, $fingerprint);
                }
                $recipe = ManufacturingRecipe::query()->with('components')->lockForUpdate()->findOrFail($data['recipe_id']);
                Inventory::query()->where('is_active', true)->findOrFail($data['inventory_id']);
                $base = Currency::query()->where('default_slot', 1)->first();
                if ($base === null) {
                    throw ValidationException::withMessages(['currency_id' => __('Set a default currency before creating production.')]);
                }
                $currency = Currency::query()->findOrFail($data['currency_id']);
                $sources = [...$recipe->components->map(fn ($line) => [...$line->only(['material_id', 'inventory_id', 'unit_id', 'currency_id', 'quantity', 'unit_cost']), 'kind' => 'consumption'])->all(),
                    ['kind' => 'output', 'material_id' => $recipe->material_id, 'inventory_id' => $data['inventory_id'], 'unit_id' => $recipe->unit_id, 'currency_id' => $currency->id, 'quantity' => $data['quantity'], 'unit_cost' => '0']];
                $ids = array_unique(array_column($sources, 'material_id'));
                $materials = Material::query()->whereKey($ids)->orderBy('id')->lockForUpdate()->get();
                if ($materials->count() !== count($ids) || $materials->contains(fn ($m) => ! $m->is_active)) {
                    throw ValidationException::withMessages(['recipe_id' => __('Select active materials in this database.')]);
                }
                $snapshots = [];
                $total = BigDecimal::zero();
                foreach ($sources as $source) {
                    Inventory::query()->where('is_active', true)->findOrFail($source['inventory_id']);
                    $mapping = MaterialUnit::query()->where('material_id', $source['material_id'])->where('unit_id', $source['unit_id'])->firstOrFail();
                    $sourceCurrency = Currency::query()->findOrFail($source['currency_id']);
                    $quantity = $source['kind'] === 'output' ? BigDecimal::of($data['quantity'])
                        : BigDecimal::of($source['quantity'])->multipliedBy($data['quantity'])->dividedBy($recipe->output_quantity, 8, RoundingMode::HalfUp);
                    if ($quantity->isZero()) {
                        throw ValidationException::withMessages(['quantity' => __('The batch is too small: a component rounds to zero. Increase the output quantity.')]);
                    }
                    if (! preg_match('/^(?:0|[1-9][0-9]{0,11})(?:\.[0-9]{1,8})?$/D', (string) $quantity)) {
                        throw ValidationException::withMessages(['quantity' => __('The scaled component quantity exceeds supported precision. Reduce the batch quantity.')]);
                    }
                    $rate = BigDecimal::of($sourceCurrency->rate_to_default)->dividedBy($currency->rate_to_default, 8, RoundingMode::HalfUp);
                    if ($rate->isZero()) {
                        throw ValidationException::withMessages(['currency_id' => __('The exchange rate rounds to zero.')]);
                    }
                    $cost = $quantity->multipliedBy($source['unit_cost'])->multipliedBy($rate)->toScale(8, RoundingMode::HalfUp);
                    $total = $total->plus($cost);
                    $snapshots[] = [...$source, 'quantity' => (string) $quantity, 'conversion_rate' => $mapping->rate_to_default,
                        'default_unit_id' => $mapping->default_unit_id, 'normalized_quantity' => (string) $quantity->multipliedBy($mapping->rate_to_default),
                        'currency_rate' => $sourceCurrency->rate_to_default, 'accepted_rate' => (string) $rate, 'total_cost' => (string) $cost];
                }
                $unitCost = $total->dividedBy($data['quantity'], 8, RoundingMode::HalfUp);
                $run = ProductionRun::create([...$data, 'base_currency_id' => $base->id, 'currency_code' => $currency->code,
                    'currency_rate' => $currency->rate_to_default, 'total_cost' => (string) $total->toScale(8), 'unit_cost' => (string) $unitCost,
                    'fingerprint' => $fingerprint, 'created_by_user_id' => $actor->id]);
                foreach ($snapshots as $snapshot) {
                    ProductionLine::create([...$snapshot, 'production_run_id' => $run->id, 'created_by_user_id' => $actor->id]);
                }

                return $run;
            });
        } catch (\Brick\Math\Exception\MathException) {
            throw ValidationException::withMessages(['quantity' => __('Production quantities must be representable with eight decimal places. Adjust the batch quantity.')]);
        } catch (UniqueConstraintViolationException $exception) {
            $existing = ProductionRun::withTrashed()->where('request_key', $data['request_key'])->first();
            if ($existing !== null) {
                return $this->retry($existing, $fingerprint);
            }
            throw $exception;
        }
    }

    private function retry(ProductionRun $run, string $fingerprint): ProductionRun
    {
        if ($run->trashed() || ! hash_equals($run->fingerprint, $fingerprint)) {
            throw ValidationException::withMessages(['request_key' => __('This request key was already used with different data.')]);
        }

        return $run;
    }
}
