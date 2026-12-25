@if($cart->items->isNotEmpty() && $methods === [])
@include('member._cannot_order')
@elseif($cart->items->isNotEmpty())
<fieldset data-methods>
    <legend>{{__('Payment Method')}}</legend>
    <div class="pay-list">
        @foreach(['qr' => __('PromptPay QR'), 'bank_transfer' => __('Bank Transfer'), 'cod' => __('Cash on Delivery')] as $method => $methodLabel)
        @if(in_array($method, $methods, true))
        <label class="pay"><input class="payment-radio" type="radio" name="payment_method" value="{{$method}}" @checked($method === $chosenMethod)> {{$methodLabel}}</label>
        @endif
        @endforeach
    </div>
</fieldset>
@if($hasFreshGoods)<p class="order-hint" id="freshNote">{{__('Fresh produce must be paid by transfer first, so cash on delivery is not available')}}</p>@endif
@if(in_array('qr', $methods, true))
<div id="qrBox" class="pay-box" @if($chosenMethod !== 'qr') hidden @endif>
    <img id="promptPayQr" width="240" height="240" @if($qr) src="{{$qr}}" alt="{{__('PromptPay QR')}} ฿{{number_format($summary['grand_total'], 2)}}" @else alt="" hidden @endif>
    <p id="promptPayWait" class="qr-wait" @if($qr) hidden @endif>{{__('Choose a province first. A QR code with your exact total will appear here.')}}</p>
    @if($account['payment_promptpay_name'] !== '')<p>{{__('Receiver')}}: <b>{{$account['payment_promptpay_name']}}</b></p>@endif
    <p class="order-hint">{{__('Scan QR code to transfer, then upload the payment slip below')}}</p>
</div>
@endif
@if(in_array('bank_transfer', $methods, true))
<div id="bankBox" class="pay-box" @if($chosenMethod !== 'bank_transfer') hidden @endif>
    <p>{{$account['payment_bank_name']}}<br><b class="bank-no">{{$account['payment_bank_account_number']}}</b><br>{{$account['payment_bank_account_name']}}</p>
    <p class="order-hint">{{__('Please transfer the exact amount and upload the slip')}}</p>
</div>
@endif
<div id="slipBox" @if($chosenMethod === 'cod') hidden @endif>
    <label for="slip">{{__('Upload Payment Slip')}}</label>
    <input type="file" id="slip" name="slip" accept="image/jpeg,image/png">
    <p class="order-hint">{{__('Image file only, maximum 5MB')}}</p>
</div>
@if($canOrder)
<input type="hidden" name="cart_key" value="{{$cartKey}}">
<button class="order-submit js-place-order-btn">{{__('Place Order')}}</button>
@endif
@endif
