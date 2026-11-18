<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Laravel's HTTP sessions and cinema screenings have distinct tables.
        if (Schema::hasTable('sessions') && Schema::hasColumn('sessions', 'payload')) {
            Schema::rename('sessions', 'http_sessions');
        }
    }

    public function down(): void
    {
        Schema::rename('http_sessions', 'sessions');
    }
};
