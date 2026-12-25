<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('settings')) return;
        // Contact and payment details start empty and are set by a super admin. Saved values are never replaced.
        $settings = [
            'company_name' => 'ไร่ไขแสงสตรอเบอร์รี่',
            'company_name_en' => 'Rai Khaisaeng Strawberry',
            'company_subtitle' => 'วิสาหกิจชุมชนแปรรูปสตรอเบอร์รี่',
            'company_address' => '134 หมู่ 4 ตำบลบ่อแก้ว อำเภอสะเมิง จังหวัดเชียงใหม่ 50250',
            'company_address_en' => '134 Moo 4, Bo Kaeo Subdistrict, Samoeng District, Chiang Mai 50250',
            'company_tax_id' => '111xxxxxxxxxx',
            'company_email' => 'info@khaisaeng-strawberry.test',
        ];
        foreach ($settings as $key => $value) {
            DB::table('settings')->insertOrIgnore(['key' => $key, 'value'=>$value, 'created_at'=>now(), 'updated_at'=>now()]);
        }
    }
    public function down(): void {}
};
