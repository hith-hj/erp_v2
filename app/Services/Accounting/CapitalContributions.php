<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Actions\Accounting\PostAccountingEntry;
use App\Models\Operational\AccountingEntry;
use App\Models\Operational\Capital;
use App\Models\Operational\Cashier;
use App\Models\Primary\User;
use App\Services\Tenancy\OperationalAccess;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class CapitalContributions
{
    public static function rules(): array
    {
        return ['kind' => ['required', Rule::in(['capital-contribution', 'capital-withdrawal'])],
            'reason' => ['required', 'string', 'max:500'],
            'request_key' => ['required', 'string', 'max:60', 'regex:/^[A-Za-z0-9_-]+$/D'],
            'lines' => ['required', 'array', 'min:1', 'max:50'],
            'lines.*' => ['required', 'array:contributor_name,cashier_id,amount'],
            'lines.*.contributor_name' => ['required', 'string', 'max:255'],
            'lines.*.cashier_id' => ['required', 'ulid'], 'lines.*.amount' => AccountingRules::amount()];
    }

    public function post(User $actor, array $input): void
    {
        app(OperationalAccess::class)->authorize($actor, 'accounting.view');
        $data = Validator::make($input, self::rules())->validate();
        app(OperationalAccess::class)->authorize($actor, 'accounting.'.AccountingRules::KINDS[$data['kind']]);
        app(OperationalAccess::class)->authorize($actor, 'cash-postings.'.($data['kind'] === 'capital-contribution' ? 'deposit' : 'withdrawal'));
        $fingerprint = hash('sha256', json_encode([$actor->id, $data], JSON_THROW_ON_ERROR));
        Capital::transactional(function () use ($actor, $data, $fingerprint): void {
            \App\Models\Operational\Currency::query()->orderBy('id')->lockForUpdate()->get();
            Capital::query()->where('slot', 1)->lockForUpdate()->firstOrFail();
            $existing = AccountingEntry::query()->where('capital_batch_key', $data['request_key'])->first();
            if ($existing !== null) {
                if (! hash_equals($existing->capital_batch_fingerprint, $fingerprint)) {
                    throw ValidationException::withMessages(['request_key' => __('This request key was already used with different data.')]);
                }

                return;
            }
            $keys = array_map(fn ($index) => $data['request_key'].'_'.$index, array_keys(array_values($data['lines'])));
            if (AccountingEntry::query()->whereIn('request_key', $keys)->exists()) {
                throw ValidationException::withMessages(['request_key' => __('This request key was already used with different data.')]);
            }
            foreach (array_values($data['lines']) as $index => $line) {
                $cashier = Cashier::query()->where('is_active', true)->findOrFail($line['cashier_id']);
                app(PostAccountingEntry::class)->handle($actor, $line + [
                    'kind' => $data['kind'], 'currency_id' => $cashier->currency_id, 'reason' => $data['reason'],
                    'request_key' => $data['request_key'].'_'.$index,
                ], null, ['key' => $data['request_key'], 'fingerprint' => $fingerprint]);
            }
        });
    }
}
