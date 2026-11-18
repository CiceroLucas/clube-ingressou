<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class CinemaTransaction
{
    // SQLite has no SELECT FOR UPDATE. A shared atomic lock serializes domain writes.
    // Redis is used in Compose; the file store supports single-host development.
    public static function run(callable $callback): mixed
    {
        return Cache::lock('cinema:write', 30)->block(5, fn () => DB::transaction($callback, 3));
    }
}
