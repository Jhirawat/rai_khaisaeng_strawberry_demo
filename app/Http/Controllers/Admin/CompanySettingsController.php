<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Support\ActivityLogger;
use App\Support\PaymentAccount;
use App\Support\PromptPayQr;
use App\Support\Vat;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class CompanySettingsController extends Controller
{
    private array $fields = [
        'company_name' => 'ไร่ไขแสงสตรอเบอร์รี่',
        'company_name_en' => 'Rai Khaisaeng Strawberry',
        'company_subtitle' => 'วิสาหกิจชุมชนแปรรูปสตรอเบอร์รี่',
        'company_address' => '134 หมู่ 4 ตำบลบ่อแก้ว อำเภอสะเมิง จังหวัดเชียงใหม่ 50250',
        'company_address_en' => '134 Moo 4, Bo Kaeo Subdistrict, Samoeng District, Chiang Mai 50250',
        'company_tax_id' => '111xxxxxxxxxx',
        'company_email' => 'info@khaisaeng-strawberry.test',
        'company_phone_1_name' => '',
        'company_phone_1' => '',
        'company_phone_2_name' => '',
        'company_phone_2' => '',
        'company_phone_3_name' => '',
        'company_phone_3' => '',
        'company_signatory_name' => 'ผู้มีอำนาจลงนาม',
        'company_map_url' => 'https://maps.app.goo.gl/GyHtBcHiVML1NudQ9',
        'site_logo_th' => 'images/logo-nav-th.png',
        'site_logo_en' => 'images/logo-nav-en.png',
        'receipt_logo_th' => 'images/logo-th.png',
        'receipt_logo_en' => 'images/logo-en.png',
        'site_favicon' => 'favicon.png',
        'social_facebook_url' => '#',
        'social_youtube_url' => '#',
        'social_line_url' => '#',
        'home_hero_image' => 'https://images.unsplash.com/photo-1464965911861-746a04b4bca6?auto=format&fit=crop&w=1600&q=80',
    ];

    public function edit()
    {
        $settings = [];
        foreach ($this->fields as $key => $default) {
            $settings[$key] = Setting::getValue($key, $default);
        }

        return view('admin.settings.company', ['settings' => $settings, 'account' => PaymentAccount::all(), 'vatRegistered' => Setting::getValue('vat_registered', '0') === '1']);
    }

    public function updatePayment(Request $request)
    {
        foreach (['payment_bank_account_number', 'payment_promptpay_id'] as $number) {
            if (is_string($request->input($number))) {
                $request->merge([$number => PromptPayQr::normalizeId($request->input($number)) ?: null]);
            }
        }
        $data = $request->validate([
            'payment_bank_name' => ['present', 'nullable', 'required_with:payment_bank_account_number,payment_bank_account_name', 'string', 'max:100'],
            'payment_bank_account_number' => ['present', 'nullable', 'required_with:payment_bank_name,payment_bank_account_name', 'regex:/^\d{10,15}$/D'],
            'payment_bank_account_name' => ['present', 'nullable', 'required_with:payment_bank_name,payment_bank_account_number', 'string', 'max:255'],
            'payment_promptpay_id' => ['present', 'nullable', 'required_with:payment_promptpay_name', function (string $attribute, mixed $value, \Closure $fail) {
                if (! is_string($value) || ! PromptPayQr::isValidId($value)) {
                    $fail('หมายเลขพร้อมเพย์ไม่ถูกต้อง ใช้เบอร์มือถือ 10 หลัก เลขบัตรประชาชน/เลขภาษี 13 หลัก หรือ e-Wallet 15 หลัก');
                }
            }],
            'payment_promptpay_name' => ['present', 'nullable', 'required_with:payment_promptpay_id', 'string', 'max:255'],
        ], [
            'required_with' => 'กรุณากรอก:attribute ให้ครบ หรือเว้นว่างทั้งชุดเพื่อปิดวิธีจ่ายนี้',
            'payment_bank_account_number.regex' => 'เลขที่บัญชีต้องเป็นตัวเลข 10-15 หลัก',
        ], PaymentAccount::LABELS);

        $changed = PaymentAccount::update($data);

        return back()->with('success', $changed ? 'บันทึกบัญชีรับเงินและประวัติการแก้ไขแล้ว' : 'ข้อมูลบัญชีรับเงินเหมือนเดิม ไม่มีการแก้ไข');
    }

    public function update(Request $request)
    {
        $rules = [];
        foreach ($this->fields as $key => $default) {
            $rules[$key] = ['nullable', 'string', 'max:5000'];
        }
        foreach (['site_logo_th_file', 'site_logo_en_file', 'receipt_logo_th_file', 'receipt_logo_en_file', 'site_favicon_file', 'home_hero_image_file'] as $fileField) {
            $rules[$fileField] = ['nullable', 'file', 'mimes:png,jpg,jpeg,webp,ico', 'max:2048'];
        }
        $rules['company_email'] = ['nullable', 'email', 'max:255'];
        $rules['company_tax_id'] = ['nullable', 'string', 'max:20'];
        $rules['vat_registered'] = ['sometimes', 'boolean'];
        $rules['company_map_url'] = ['nullable', 'url:http,https', 'max:2048'];
        foreach (['social_facebook_url', 'social_youtube_url', 'social_line_url'] as $urlField) {
            $rules[$urlField] = ['nullable', 'string', 'max:2048', function (string $attribute, mixed $value, \Closure $fail) {
                if ($value === '#' || $value === '') {
                    return;
                }
                $scheme = parse_url((string) $value, PHP_URL_SCHEME);
                if (! filter_var($value, FILTER_VALIDATE_URL) || ! in_array($scheme, ['http', 'https'], true)) {
                    $fail('ลิงก์ Social ต้องขึ้นต้นด้วย http:// หรือ https://');
                }
            }];
        }
        $data = $request->validate($rules);
        $vatOn = $request->has('vat_registered') ? $request->boolean('vat_registered') : Setting::getValue('vat_registered', '0') === '1';
        $taxId = $request->exists('company_tax_id') ? $request->input('company_tax_id') : Setting::getValue('company_tax_id', '');
        if ($vatOn && ! Vat::isValidTaxId((string) $taxId)) {
            throw ValidationException::withMessages(['company_tax_id' => 'เปิด VAT ได้เมื่อกรอกเลขประจำตัวผู้เสียภาษี 13 หลักที่ถูกต้องแล้ว']);
        }
        if ($request->has('vat_registered')) {
            Setting::setValue('vat_registered', $vatOn ? '1' : '0');
        }
        foreach ($this->fields as $key => $default) {
            if (! str_ends_with($key, '_file')) {
                // Contact details may be cleared on purpose; a field left out of the request is never touched.
                $clears = str_starts_with($key, 'company_phone_') && $request->exists($key);
                Setting::setValue($key, $data[$key] ?? ($clears ? '' : Setting::getValue($key, $default)));
            }
        }

        $fileMap = [
            'site_logo_th_file' => 'site_logo_th',
            'site_logo_en_file' => 'site_logo_en',
            'receipt_logo_th_file' => 'receipt_logo_th',
            'receipt_logo_en_file' => 'receipt_logo_en',
            'site_favicon_file' => 'site_favicon',
            'home_hero_image_file' => 'home_hero_image',
        ];
        foreach ($fileMap as $input => $settingKey) {
            if ($request->hasFile($input)) {
                $oldPath = (string) Setting::getValue($settingKey, '');
                if (str_starts_with($oldPath, 'storage/settings/')) {
                    Storage::disk('public')->delete(substr($oldPath, 8));
                }
                $path = $request->file($input)->store('settings', 'public');
                Setting::setValue($settingKey, 'storage/'.$path);
            }
        }
        ActivityLogger::log('settings.company_updated', null, ['updated_fields' => array_keys($data), 'vat_registered' => $vatOn]);

        return back()->with('success', 'บันทึกข้อมูลร้านค้าและโลโก้เรียบร้อยแล้ว');
    }
}
