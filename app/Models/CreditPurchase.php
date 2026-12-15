<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CreditPurchase extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['amount_units' => 'integer'];
    }
}
