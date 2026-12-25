<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Null means the order was placed without VAT, whatever the setting says later.
        Schema::table('orders', fn (Blueprint $table) => $table->decimal('vat_rate', 5, 2)->nullable()->after('vat_amount'));

        // Orders already placed keep their amounts; only the rate those amounts imply is written down.
        DB::table('orders')->where('vat_amount', '>', 0)->where('before_vat_amount', '>', 0)
            ->update(['vat_rate' => DB::raw('ROUND(vat_amount * 100.0 / before_vat_amount, 0)')]);
    }

    public function down(): void
    {
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn('vat_rate'));
    }
};
