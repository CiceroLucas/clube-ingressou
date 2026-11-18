<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Room extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['layout' => 'array'];
    }
}
