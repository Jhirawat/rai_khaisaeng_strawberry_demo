<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('carts', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->nullable()->change();
            $table->string('guest_token', 64)->nullable()->unique();
        });
        Schema::table('orders', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->nullable()->change();
            $table->string('guest_token', 64)->nullable()->index();
            $table->string('guest_name')->nullable();
            $table->string('guest_phone', 10)->nullable();
            $table->index(['guest_phone', 'created_at']);
        });
    }

    public function down(): void
    {
        // Rolling back would have to delete real orders or attach them to the wrong person.
        if (DB::table('orders')->whereNull('user_id')->exists() || DB::table('carts')->whereNull('user_id')->exists()) {
            throw new RuntimeException('Guest orders or carts exist; this migration cannot be rolled back safely.');
        }
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['guest_phone', 'created_at']);
            $table->dropIndex(['guest_token']);
            $table->dropColumn(['guest_token', 'guest_name', 'guest_phone']);
            $table->unsignedBigInteger('user_id')->nullable(false)->change();
        });
        Schema::table('carts', function (Blueprint $table) {
            $table->dropUnique(['guest_token']);
            $table->dropColumn('guest_token');
            $table->unsignedBigInteger('user_id')->nullable(false)->change();
        });
    }
};
