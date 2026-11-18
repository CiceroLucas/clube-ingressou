<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Ticket extends Model
{
    use HasUuids;

    protected $guarded = [];
    protected $hidden = ['qr_code_hash'];

    protected function casts(): array
    {
        return ['qr_payload' => 'encrypted', 'checked_in_at' => 'datetime', 'subscription_credit' => 'boolean'];
    }

    public function seat(): BelongsTo
    {
        return $this->belongsTo(SessionSeat::class, 'session_seat_id');
    }
}
