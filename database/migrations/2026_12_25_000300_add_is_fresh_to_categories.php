<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('categories', fn (Blueprint $table) => $table->boolean('is_fresh')->default(false)->after('is_active'));

        // One-time start value for the farm's own category. From here on only the admin's tick decides.
        DB::table('categories')->whereIn('slug', ['strawberry-fresh', 'fresh-strawberry'])
            ->orWhereIn('name', ['สตรอว์เบอร์รีสด', 'สตรอว์เบอร์รี่สด', 'สตรอเบอร์รี่สด'])
            ->update(['is_fresh' => true]);
    }

    public function down(): void
    {
        Schema::table('categories', fn (Blueprint $table) => $table->dropColumn('is_fresh'));
    }
};
