<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Subscription extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['current_period_start' => 'datetime', 'current_period_end' => 'datetime', 'cancel_at_period_end' => 'boolean'];
    }

    public function usable(): bool
    {
        return $this->status === 'active' && $this->current_period_end?->isFuture();
    }

    public function plan(): array
    {
        return config('cinema.plans.'.$this->plan_slug, []);
    }
}
