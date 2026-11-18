<?php

declare(strict_types=1);

namespace App\Actions\Accounting;

use App\Models\Operational\BudgetReport;
use App\Models\Operational\Currency;
use App\Models\Primary\User;
use App\Services\Accounting\AccountingRules;
use App\Services\Accounting\FinancialPosition;
use App\Services\Finance\TradeRetry;
use App\Services\Tenancy\OperationalAccess;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class SaveBudgetReport
{
    public function handle(User $actor, array $input): BudgetReport
    {
        app(OperationalAccess::class)->authorize($actor, 'budgets.create');
        $data = Validator::make($input, AccountingRules::budget())->validate();
        ksort($data['rates']);
        $fingerprint = hash('sha256', json_encode([$actor->id, $data], JSON_THROW_ON_ERROR));

        return app(TradeRetry::class)->run(BudgetReport::class, $data['request_key'], $fingerprint, fn () => BudgetReport::transactional(function () use ($actor, $data, $fingerprint): BudgetReport {
            if ($existing = BudgetReport::query()->where('request_key', $data['request_key'])->first()) {
                if (! hash_equals($existing->fingerprint, $fingerprint)) {
                    throw ValidationException::withMessages(['request_key' => __('This request key was already used with different data.')]);
                }

                return $existing;
            }
            $currencies = Currency::withTrashed()->orderBy('id')->get()->keyBy('id');
            foreach ($currencies as $currency) {
                app(\App\Services\Tenancy\ArchivedDataAccess::class)->authorize($actor, $currency);
            }
            if (! isset($currencies[$data['currency_id']]) || $currencies[$data['currency_id']]->trashed()
                || array_diff(array_keys($data['rates']), $currencies->keys()->all()) !== []
                || array_diff($currencies->keys()->all(), array_keys($data['rates'])) !== []
                || ! BigDecimal::of($data['rates'][$data['currency_id']] ?? '0')->isEqualTo(1)) {
                throw ValidationException::withMessages(['rates' => __('Provide a positive rate for every currency and rate 1 for the reporting currency.')]);
            }

            return BudgetReport::create(['cutoff' => $data['cutoff'], 'currency_id' => $data['currency_id'], 'inputs' => $data,
                'report' => app(FinancialPosition::class)->build($data, $currencies->pluck('code', 'id')->all()),
                'request_key' => $data['request_key'], 'fingerprint' => $fingerprint, 'created_by_user_id' => $actor->id]);
        }));
    }

    public function delete(User $actor, string $id, int $version): void
    {
        app(OperationalAccess::class)->authorize($actor, 'budgets.delete');
        BudgetReport::transactional(function () use ($id, $version): void {
            $record = BudgetReport::query()->lockForUpdate()->findOrFail($id);
            $record->saveWithVersion($version);
            $record->delete();
        });
    }
}
