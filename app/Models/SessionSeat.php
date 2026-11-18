<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SessionSeat extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['reserved_until' => 'datetime'];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(CinemaSession::class, 'session_id');
    }
}
