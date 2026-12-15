<?php

namespace App\Models;

use App\Enums\GenerationStatus;
use App\Services\Money;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;
use Shamaseen\Repository\Utility\Model;

/**
 * @property GenerationStatus $status
 * @property \Illuminate\Support\Carbon|null $image_url_expires_at
 * @property \Illuminate\Support\Carbon|null $completed_at
 */
class Generation extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'status' => GenerationStatus::class,
            'reserved_units' => 'integer',
            'reference_images' => 'array', 'rates' => 'array', 'usage' => 'array',
            'image_url_expires_at' => 'datetime', 'completed_at' => 'datetime',
            'last_polled_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(fn(self $generation) => $generation->id ??= (string) Str::uuid());
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected function getProviderCostAttribute(): ?string
    {
        return $this->provider_cost_nanos === null ? null : Money::formatNanos($this->provider_cost_nanos);
    }

    protected function getUserChargeAttribute(): ?string
    {
        return $this->user_charge_picos === null ? null : Money::formatPicos($this->user_charge_picos);
    }

    protected function getEstimatedChargeAttribute(): string
    {
        return Money::formatPicos($this->estimated_provider_nanos * 125);
    }
}
