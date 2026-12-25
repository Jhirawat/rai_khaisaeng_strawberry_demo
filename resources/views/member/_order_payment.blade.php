@if($cart->items->isEmpty())
<p class="mb-0">{{__('Choose products first')}}</p>
@elseif($methods === [])
@include('member._cannot_order')
@else
<div class="row g-3">
    @foreach(['qr' => __('PromptPay QR'), 'bank_transfer' => __('Bank Transfer'), 'cod' => __('Cash on Delivery')] as $method => $methodLabel)
    @if(in_array($method, $methods, true))<div class="col-md-4"><label class="payment-card w-100"><input class="form-check-input me-2 payment-radio" type="radio" name="payment_method" value="{{$method}}" @checked($method === $chosenMethod)> {{$methodLabel}}</label></div>@endif
    @endforeach
</div>
@if($hasFreshGoods)<p class="mt-3 mb-0" id="freshNote"><i class="bi bi-info-circle" aria-hidden="true"></i> {{__('Fresh produce must be paid by transfer first, so cash on delivery is not available')}}</p>@endif
@error('payment_method')<div class="text-danger small mt-2">{{$message}}</div>@enderror
@if(in_array('qr', $methods, true))
<div id="qrBox" class="payment-info mt-4 text-center">
    <div class="small text-muted">{{__('Grand Total')}}</div><div class="fs-4 text-danger fw-bold mb-2" data-summary-total>฿{{number_format($summary['grand_total'],2)}}</div>
    <img id="promptPayQr" class="img-fluid rounded-4 border bg-white" width="300" height="300" @if($qr) src="{{$qr}}" alt="{{__('PromptPay QR')}} ฿{{number_format($summary['grand_total'],2)}}" @else alt="" hidden @endif>
    <p id="promptPayWait" class="promptpay-wait" role="status" @if($qr) hidden @endif>{{__('Choose a province first. A QR code with your exact total will appear here.')}}</p>
    @if($account['payment_promptpay_name'] !== '')<div class="mt-2"><span class="text-muted">{{__('Receiver')}}:</span> <b>{{$account['payment_promptpay_name']}}</b></div>@endif
    <p class="mt-2 mb-0 text-muted">{{__('Scan QR code to transfer, then upload the payment slip below')}}</p>
</div>
@endif
@if(in_array('bank_transfer', $methods, true))
<div id="bankBox" class="payment-info mt-4" style="display:none">
    <div class="bank-transfer-card rounded-4 p-4">
        <div class="d-flex align-items-center gap-3 mb-3"><div class="bank-icon"><i class="bi bi-bank"></i></div><div><h5 class="fw-bold mb-0">{{$account['payment_bank_name']}}</h5><div class="text-muted small">{{__('Bank Transfer Account')}}</div></div></div>
        <div class="row g-3 align-items-center"><div class="col-md-7"><div class="small text-muted">{{__('Account Number')}}</div><div class="fs-3 fw-bold bank-number">{{$account['payment_bank_account_number']}}</div><div class="mt-2"><span class="text-muted">{{__('Account Name')}}:</span> <b>{{$account['payment_bank_account_name']}}</b></div></div><div class="col-md-5 text-md-end"><div class="small text-muted">{{__('Grand Total')}}</div><div class="fs-3 fw-bold text-danger" data-summary-total>฿{{number_format($summary['grand_total'],2)}}</div><div class="small text-muted mt-1">{{__('Please transfer the exact amount and upload the slip')}}</div></div></div>
    </div>
</div>
@endif
@if(in_array('cod', $methods, true))
<div id="codBox" class="payment-info mt-4" style="display:none"><div class="alert alert-warning rounded-4 mb-0">เลือก{{__('Cash on Delivery')}} ระบบจะให้แอดมินตรวจสอบและจัดส่งตามสถานะคำสั่งซื้อ</div></div>
@endif
<div id="slipBox" class="mt-4"><label class="form-label fw-bold">{{__('Upload Payment Slip')}}</label><input type="file" name="slip" class="form-control rounded-pill" accept="image/*"><div class="form-text">{{__('Image file only, maximum 5MB')}}</div></div>
@endif
