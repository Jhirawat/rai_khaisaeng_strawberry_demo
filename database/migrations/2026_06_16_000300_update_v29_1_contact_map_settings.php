<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $updates = [
            'company_map_url' => 'https://maps.app.goo.gl/GyHtBcHiVML1NudQ9',
        ];
        foreach ($updates as $key => $value) {
            DB::table('settings')->insertOrIgnore(['key' => $key, 'value' => $value, 'updated_at' => now(), 'created_at' => now()]);
        }
    }

    public function down(): void
    {
        // Keep current production contact/map settings unchanged on rollback.
    }
};
