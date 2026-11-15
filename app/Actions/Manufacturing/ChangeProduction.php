<?php

declare(strict_types=1);

namespace App\Actions\Manufacturing;

use App\Actions\Inventory\PostStockMovement;
use App\Models\Operational\Inventory;
use App\Models\Operational\Material;
use App\Models\Operational\MaterialUnit;
use App\Models\Operational\ProductionRun;
use App\Models\Primary\User;
use App\Services\Manufacturing\ManufacturingRules;
use App\Services\Tenancy\OperationalAccess;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class ChangeProduction
{
    public function handle(User $actor, string $id, string $operation, array $input): ProductionRun
    {
        abort_unless(in_array($operation, ['post', 'reverse', 'delete'], true), 404);
        app(OperationalAccess::class)->authorize($actor, 'manufacturing.'.$operation);
        $data = Validator::make($input, ManufacturingRules::transition())->validate();
        $data['version'] = (int) $data['version'];
        if ($operation === 'reverse' && mb_trim($data['reason'] ?? '') === '') {
            throw ValidationException::withMessages(['reason' => __('A reversal reason is required.')]);
        }

        return ProductionRun::transactional(function () use ($actor, $id, $operation, $data): ProductionRun {
            $run = ProductionRun::query()->lockForUpdate()->findOrFail($id);
            $done = $operation === 'post' ? 'posted' : 'reversed';
            if ($operation !== 'delete' && $run->status === $done && $run->version === $data['version'] + 1
                && ($operation !== 'reverse' || $run->reversal_reason === $data['reason'])) {
                return $run;
            }
            $required = $operation === 'reverse' ? 'posted' : 'draft';
            if ($run->status !== $required) {
                throw ValidationException::withMessages(['record' => __('This production action is not available in the current state.')]);
            }
            if ($run->version !== $data['version']) {
                throw \App\Exceptions\StaleRecordException::for(ProductionRun::class, $run->id, $data['version'], $run->version);
            }
            if ($operation === 'delete') {
                $run->delete();

                return $run;
            }
            $lines = $run->lines()->get();
            // Match the stock action's material-before-inventory order, globally sorted for the whole run.
            Material::query()->whereKey($lines->pluck('material_id')->unique())->orderBy('id')->lockForUpdate()->get();
            Inventory::query()->whereKey($lines->pluck('inventory_id')->unique())->orderBy('id')->lockForUpdate()->get();
            // Reverse the finished output before returning inputs. All effects share this transaction.
            $lines = $operation === 'reverse' ? $lines->sortBy(fn ($line) => $line->kind === 'output' ? 0 : 1) : $lines->sortBy(fn ($line) => $line->kind === 'consumption' ? 0 : 1);
            foreach ($lines as $line) {
                $mapping = MaterialUnit::query()->where('material_id', $line->material_id)->where('unit_id', $line->unit_id)->firstOrFail();
                if ($mapping->default_unit_id !== $line->default_unit_id || ! BigDecimal::of($mapping->rate_to_default)->isEqualTo($line->conversion_rate)) {
                    throw ValidationException::withMessages(['record' => __('Unit conversions changed. Create a new production draft.')]);
                }
                $receipt = $line->kind === 'output';
                if ($operation === 'reverse') {
                    $receipt = ! $receipt;
                }
                $movement = app(PostStockMovement::class)->handle($actor, [
                    'kind' => $receipt ? 'receipt' : 'withdrawal', 'inventory_id' => $line->inventory_id,
                    'material_id' => $line->material_id, 'unit_id' => $line->unit_id, 'quantity' => $line->quantity,
                    'reason' => $operation === 'reverse' ? $data['reason'] : __('Production').' '.$run->id,
                    'request_key' => 'production-'.$operation.'-'.$line->id,
                ]);
                $line->{$operation === 'post' ? 'stock_movement_id' : 'reversal_movement_id'} = $movement->id;
                $line->save();
            }
            $run->status = $done;
            $run->reversal_reason = $operation === 'reverse' ? $data['reason'] : null;
            $run->saveWithVersion($data['version']);

            return $run;
        });
    }
}
