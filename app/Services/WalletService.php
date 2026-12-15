<?php

namespace App\Services;

use App\Enums\GenerationStatus;
use App\Models\CreditPurchase;
use App\Models\Generation;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class WalletService
{
    public const PURCHASE_UNITS = 1_000_000_000_000; // $10

    public function purchase(User $user): void
    {
        DB::transaction(function () use ($user) {
            $locked = User::query()->lockForUpdate()->findOrFail($user->id);
            $locked->balance_units += self::PURCHASE_UNITS;
            $locked->save();
            CreditPurchase::create(['user_id' => $locked->id, 'amount_units' => self::PURCHASE_UNITS]);
        });
    }

    public function reserve(Generation $generation, int $units): bool
    {
        return DB::transaction(function () use ($generation, $units) {
            $locked = Generation::query()->lockForUpdate()->findOrFail($generation->id);
            if ($locked->status !== GenerationStatus::Submitting) {
                return false;
            }
            if ($locked->reserved_units > 0) {
                return true;
            }
            $user = User::query()->lockForUpdate()->findOrFail($locked->user_id);
            if ($units < 0 || $user->balance_units - $user->reserved_units < $units) {
                $locked->update(['status' => GenerationStatus::Failed, 'error_code' => 'insufficient_balance',
                    'error_message' => 'Add credits before generating this image.',
                    'provider_cost_nanos' => 0, 'user_charge_picos' => 0]);

                return false;
            }
            $user->reserved_units += $units;
            $user->save();
            $locked->update(['reserved_units' => $units]);

            return true;
        });
    }

    /** Call with the generation row locked inside a transaction. */
    public function finish(Generation $generation, array $fields): void
    {
        if ($generation->status->isTerminal()) {
            return;
        }
        $reserved = $generation->reserved_units;
        if ($reserved > 0) {
            $user = User::query()->lockForUpdate()->findOrFail($generation->user_id);
            $user->reserved_units -= $reserved;
            $user->balance_units -= (int) ($fields['user_charge_picos'] ?? 0);
            $user->save();
        }
        $generation->update([...$fields, 'reserved_units' => 0]);
    }
}
