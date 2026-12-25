@extends('layouts.admin')
@section('title','ตั้งค่าข้อมูลร้านค้า')
@section('content')
<div class="content-card p-4 mb-4">
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-3">
        <div>
            <div class="text-muted small">หน้าหลัก &gt; ตั้งค่าระบบ &gt; ข้อมูลร้านค้า</div>
            <h2 class="fw-bold mb-1">ตั้งค่าข้อมูลร้านค้า / ใบเสร็จ</h2>
            <p class="text-muted mb-0">ข้อมูลนี้จะถูกนำไปใช้ในใบเสร็จ Footer แผนที่ และข้อมูลติดต่อหน้าร้าน</p>
        </div>
        <span class="badge rounded-pill text-bg-success px-3 py-2">Company Profile</span>
    </div>
</div>
<form method="POST" action="{{route('admin.company-settings.update')}}" enctype="multipart/form-data">
@csrf @method('PATCH')
<div class="row g-4">
    <div class="col-lg-7">
        <div class="content-card p-4 mb-4">
            <h5 class="fw-bold mb-3"><i class="bi bi-shop me-2 text-danger"></i>ข้อมูลร้านค้า</h5>
            <div class="row g-3">
                <div class="col-md-6"><label class="form-label">ชื่อร้าน / วิสาหกิจ</label><input class="form-control rounded-pill" name="company_name" value="{{old('company_name',$settings['company_name'])}}"></div>
                <div class="col-md-6"><label class="form-label">ชื่อร้านภาษาอังกฤษ</label><input class="form-control rounded-pill" name="company_name_en" value="{{old('company_name_en',$settings['company_name_en'])}}"></div>
                <div class="col-12"><label class="form-label">คำอธิบายกิจการ</label><input class="form-control rounded-pill" name="company_subtitle" value="{{old('company_subtitle',$settings['company_subtitle'])}}"></div>
                <div class="col-12"><label class="form-label">ที่ตั้งภาษาไทย</label><textarea class="form-control rounded-4" name="company_address" rows="3">{{old('company_address',$settings['company_address'])}}</textarea></div>
                <div class="col-12"><label class="form-label">ที่ตั้งภาษาอังกฤษ</label><textarea class="form-control rounded-4" name="company_address_en" rows="3">{{old('company_address_en',$settings['company_address_en'])}}</textarea></div>
                <div class="col-md-6"><label class="form-label">เลขประจำตัวผู้เสียภาษี</label><input class="form-control rounded-pill @error('company_tax_id') is-invalid @enderror" name="company_tax_id" aria-label="เลขประจำตัวผู้เสียภาษี" value="{{old('company_tax_id',$settings['company_tax_id'])}}" inputmode="numeric">@error('company_tax_id')<div class="invalid-feedback">{{$message}}</div>@enderror<div class="form-text">ต้องเป็นเลขจริง 13 หลักจึงจะนำใบเสร็จไปใช้งานจริงได้</div></div>
                <div class="col-12"><div class="form-check form-switch"><input type="hidden" name="vat_registered" value="0"><input class="form-check-input" type="checkbox" role="switch" id="vat_registered" name="vat_registered" value="1" @checked(old('vat_registered',$vatRegistered ? '1' : '0') === '1')><label class="form-check-label fw-bold" for="vat_registered">จดทะเบียนภาษีมูลค่าเพิ่ม (VAT) แล้ว</label></div><div class="form-text">เปิดเฉพาะเมื่อจดทะเบียนแล้วและกรอกเลข 13 หลักถูกต้อง · ราคาที่ลูกค้าจ่ายไม่เปลี่ยน · มีผลกับออเดอร์ใหม่เท่านั้น</div></div>
                <div class="col-md-6"><label class="form-label">Email</label><input class="form-control rounded-pill" name="company_email" value="{{old('company_email',$settings['company_email'])}}"></div>
                <div class="col-md-6"><label class="form-label">ชื่อผู้มีอำนาจลงนามในใบเสร็จ</label><input class="form-control rounded-pill" name="company_signatory_name" value="{{old('company_signatory_name',$settings['company_signatory_name'])}}" placeholder="ชื่อผู้ขายหรือผู้มีอำนาจลงนาม"></div>
                <div class="col-12"><label class="form-label">ลิงก์ Google Maps</label><input class="form-control rounded-pill" name="company_map_url" value="{{old('company_map_url',$settings['company_map_url'])}}"></div>
            </div>
        </div>
    </div>
    <div class="col-lg-5">

        <div class="content-card p-4 mb-4">
            <h5 class="fw-bold mb-3"><i class="bi bi-image me-2 text-danger"></i>โลโก้ / Favicon</h5>
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">โลโก้ Navbar ภาษาไทย</label>
                    <input type="file" class="form-control rounded-pill" name="site_logo_th_file" accept="image/*,.ico">
                    <div class="mt-2 border rounded-4 p-2 bg-light"><img src="{{asset($settings['site_logo_th'])}}" style="max-height:70px;max-width:100%" alt="logo th"></div>
                </div>
                <div class="col-md-6">
                    <label class="form-label">โลโก้ Navbar ภาษาอังกฤษ</label>
                    <input type="file" class="form-control rounded-pill" name="site_logo_en_file" accept="image/*,.ico">
                    <div class="mt-2 border rounded-4 p-2 bg-light"><img src="{{asset($settings['site_logo_en'])}}" style="max-height:70px;max-width:100%" alt="logo en"></div>
                </div>
                <div class="col-md-6">
                    <label class="form-label">โลโก้ใบเสร็จภาษาไทย</label>
                    <input type="file" class="form-control rounded-pill" name="receipt_logo_th_file" accept="image/*,.ico">
                    <div class="mt-2 border rounded-4 p-2 bg-light"><img src="{{asset($settings['receipt_logo_th'])}}" style="max-height:90px;max-width:100%" alt="receipt logo th"></div>
                </div>
                <div class="col-md-6">
                    <label class="form-label">โลโก้ใบเสร็จภาษาอังกฤษ</label>
                    <input type="file" class="form-control rounded-pill" name="receipt_logo_en_file" accept="image/*,.ico">
                    <div class="mt-2 border rounded-4 p-2 bg-light"><img src="{{asset($settings['receipt_logo_en'])}}" style="max-height:90px;max-width:100%" alt="receipt logo en"></div>
                </div>
                <div class="col-12">
                    <label class="form-label">Favicon</label>
                    <input type="file" class="form-control rounded-pill" name="site_favicon_file" accept="image/*,.ico">
                    <div class="mt-2 d-flex align-items-center gap-2"><img src="{{asset($settings['site_favicon'])}}" style="width:38px;height:38px;object-fit:contain" alt="favicon"><span class="text-muted small">ใช้แสดงบนแท็บ Browser</span></div>
                </div>
                <div class="col-12">
                    <label class="form-label">รูปพื้นหลังข้อความหน้าแรก</label>
                    <input type="file" class="form-control rounded-pill" name="home_hero_image_file" accept="image/*">
                    <div class="mt-2 border rounded-4 p-2 bg-light">
                        <img src="{{ str_starts_with($settings['home_hero_image'] ?? '', 'http') ? $settings['home_hero_image'] : asset($settings['home_hero_image'] ?? 'images/products/placeholder.svg') }}" style="max-height:120px;width:100%;object-fit:cover" alt="home hero image">
                    </div>
                    <div class="form-text">ใช้เป็นรูปหลังข้อความ “สตรอว์เบอร์รี่สดใหม่และสินค้าแปรรูปคุณภาพ” หน้าแรก</div>
                </div>
            </div>
        </div>
        <div class="content-card p-4 mb-4">
            <h5 class="fw-bold mb-3"><i class="bi bi-telephone me-2 text-danger"></i>เบอร์ติดต่อ</h5>
            @for($i=1;$i<=3;$i++)
            <div class="row g-2 mb-3">
                <div class="col-5"><input class="form-control rounded-pill" name="company_phone_{{$i}}_name" value="{{old('company_phone_'.$i.'_name',$settings['company_phone_'.$i.'_name'])}}" placeholder="ชื่อผู้ติดต่อ"></div>
                <div class="col-7"><input class="form-control rounded-pill" name="company_phone_{{$i}}" value="{{old('company_phone_'.$i,$settings['company_phone_'.$i])}}" placeholder="เบอร์โทร"></div>
            </div>
            @endfor
        </div>

        <div class="content-card p-4 mb-4">
            <h5 class="fw-bold mb-3"><i class="bi bi-share me-2 text-danger"></i>ช่องทางติดต่อ Social</h5>
            <div class="mb-3"><label class="form-label"><i class="bi bi-facebook text-primary me-1"></i>Facebook URL</label><input class="form-control rounded-pill" name="social_facebook_url" value="{{old('social_facebook_url',$settings['social_facebook_url'] ?? '#')}}" placeholder="https://facebook.com/..."></div>
            <div class="mb-3"><label class="form-label"><i class="bi bi-youtube text-danger me-1"></i>YouTube URL</label><input class="form-control rounded-pill" name="social_youtube_url" value="{{old('social_youtube_url',$settings['social_youtube_url'] ?? '#')}}" placeholder="https://youtube.com/..."></div>
            <div class="mb-0"><label class="form-label"><i class="bi bi-line text-success me-1"></i>LINE URL</label><input class="form-control rounded-pill" name="social_line_url" value="{{old('social_line_url',$settings['social_line_url'] ?? '#')}}" placeholder="https://line.me/..."></div>
        </div>
        <div class="content-card p-4">
            <h5 class="fw-bold mb-3">ตัวอย่างข้อมูลบนใบเสร็จ</h5>
            <div class="border rounded-4 p-3 bg-light">
                <h5 class="fw-bold mb-1" data-preview-field="company_name">{{$settings['company_name']}}</h5>
                <div data-preview-field="company_subtitle">{{$settings['company_subtitle']}}</div>
                <div class="small mt-2" data-preview-field="company_address">{{$settings['company_address']}}</div>
                <div class="small">เลขผู้เสียภาษี: <span data-preview-field="company_tax_id">{{$settings['company_tax_id']}}</span></div>
                <div class="small">Email: <span data-preview-field="company_email">{{$settings['company_email']}}</span></div>
                <div class="small">โทร: <span data-preview-phones>{{collect([1,2,3])->map(fn($n)=>$settings['company_phone_'.$n])->filter()->implode(', ') ?: '—'}}</span></div>
            </div>
        </div>
    </div>
</div>
<div class="position-sticky bottom-0 bg-white p-3 rounded-4 shadow-sm mt-4 d-flex justify-content-end gap-2">
    <a href="{{route('admin.dashboard')}}" class="btn btn-light rounded-pill px-4">ยกเลิก</a>
    <button class="btn btn-danger rounded-pill px-5">บันทึกข้อมูลร้านค้า</button>
</div>
</form>
<form method="POST" action="{{route('admin.payment-settings.update')}}" class="content-card p-4 mt-4" id="payment-account">
    @csrf @method('PATCH')
    <h5 class="fw-bold mb-1"><i class="bi bi-bank me-2"></i>บัญชีรับเงิน</h5>
    <p class="text-muted">วิธีจ่ายที่กรอกไม่ครบจะไม่แสดงให้ลูกค้าเห็น · ทุกการแก้ไขเก็บประวัติว่าใครแก้ เมื่อไร จากอะไรเป็นอะไร</p>
    <div class="row g-4">
        <div class="col-lg-6"><h6 class="fw-bold">พร้อมเพย์ (สร้าง QR พร้อมยอดให้เอง)</h6><div class="row g-3">
                <div class="col-md-6"><label class="form-label" for="payment_promptpay_id">หมายเลขพร้อมเพย์</label><input id="payment_promptpay_id" class="form-control rounded-pill @error('payment_promptpay_id') is-invalid @enderror" name="payment_promptpay_id" value="{{old('payment_promptpay_id',$account['payment_promptpay_id'])}}" placeholder="เบอร์มือถือ หรือเลข 13 หลัก" autocomplete="off" inputmode="numeric" maxlength="25">@error('payment_promptpay_id')<div class="invalid-feedback">{{$message}}</div>@enderror</div>
                <div class="col-md-6"><label class="form-label" for="payment_promptpay_name">ชื่อผู้รับ</label><input id="payment_promptpay_name" class="form-control rounded-pill @error('payment_promptpay_name') is-invalid @enderror" name="payment_promptpay_name" value="{{old('payment_promptpay_name',$account['payment_promptpay_name'])}}" placeholder="ชื่อที่ลูกค้าเห็นตอนโอน" autocomplete="off">@error('payment_promptpay_name')<div class="invalid-feedback">{{$message}}</div>@enderror</div>
        </div></div>
        <div class="col-lg-6"><h6 class="fw-bold">โอนเข้าบัญชีธนาคาร</h6><div class="row g-3">
                <div class="col-md-6"><label class="form-label" for="payment_bank_name">ธนาคาร</label><input id="payment_bank_name" class="form-control rounded-pill @error('payment_bank_name') is-invalid @enderror" name="payment_bank_name" value="{{old('payment_bank_name',$account['payment_bank_name'])}}" placeholder="ชื่อธนาคาร" autocomplete="off">@error('payment_bank_name')<div class="invalid-feedback">{{$message}}</div>@enderror</div>
                <div class="col-md-6"><label class="form-label" for="payment_bank_account_number">เลขที่บัญชี</label><input id="payment_bank_account_number" class="form-control rounded-pill @error('payment_bank_account_number') is-invalid @enderror" name="payment_bank_account_number" value="{{old('payment_bank_account_number',$account['payment_bank_account_number'])}}" placeholder="ตัวเลข 10-15 หลัก" autocomplete="off" inputmode="numeric" maxlength="25">@error('payment_bank_account_number')<div class="invalid-feedback">{{$message}}</div>@enderror</div>
                <div class="col-md-6"><label class="form-label" for="payment_bank_account_name">ชื่อบัญชี</label><input id="payment_bank_account_name" class="form-control rounded-pill @error('payment_bank_account_name') is-invalid @enderror" name="payment_bank_account_name" value="{{old('payment_bank_account_name',$account['payment_bank_account_name'])}}" placeholder="ตามหน้าสมุดบัญชี" autocomplete="off">@error('payment_bank_account_name')<div class="invalid-feedback">{{$message}}</div>@enderror</div>
        </div></div>
    </div>
    <div class="d-flex flex-wrap justify-content-end align-items-center gap-3 mt-4">
        <a href="{{route('admin.activity-logs.index',['action'=>\App\Support\PaymentAccount::HISTORY_ACTION])}}">ดูประวัติการแก้ไข</a>
        <button class="btn btn-danger rounded-pill px-5" onclick="return confirm('ยืนยันแก้บัญชีรับเงิน? ลูกค้าจะโอนเข้าบัญชีนี้ทันที')">บันทึกบัญชีรับเงิน</button>
    </div>
</form>
<script>
document.querySelectorAll('[data-preview-field]').forEach(output=>{
    const input=document.querySelector(`[name="${output.dataset.previewField}"]`);
    input?.addEventListener('input',()=>output.textContent=input.value || '—');
});
const phonePreview=document.querySelector('[data-preview-phones]');
document.querySelectorAll('[name^="company_phone_"]:not([name$="_name"])').forEach(input=>input.addEventListener('input',()=>{
    phonePreview.textContent=[1,2,3].map(i=>document.querySelector(`[name="company_phone_${i}"]`)?.value).filter(Boolean).join(', ') || '—';
}));
document.querySelectorAll('input[type="file"]').forEach(input=>input.addEventListener('change',()=>{
    const image=input.parentElement?.querySelector('img') || input.nextElementSibling?.querySelector('img');
    if(image && input.files?.[0]) image.src=URL.createObjectURL(input.files[0]);
}));
</script>
@endsection
