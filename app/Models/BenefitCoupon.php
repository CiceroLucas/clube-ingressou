<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BenefitCoupon extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['cycle_start' => 'datetime', 'expires_at' => 'datetime', 'redeemed_at' => 'datetime'];
    }
}
