@extends('layouts.app')
@section('content')
<div class="container">
    <div class="mb-4">
        <h2 class="fw-bold mb-1">{{__('Checkout')}}</h2>
        @auth<p class="text-muted mb-0">{{__('Select address, review products, and choose payment method')}}</p>@endauth
        @guest<p class="mb-0">{{__('Order right away. No account needed.')}} <a href="{{route('login')}}">{{__('Have an account? Login')}}</a></p>@endguest
    </div>

    @if($errors->any())
        <div class="alert alert-danger rounded-4 shadow-sm">
            <div class="fw-bold mb-1">{{__('Please check your information before placing order')}}</div>
            <ul class="mb-0">
                @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
            </ul>
        </div>
    @endif

    <form method="post" enctype="multipart/form-data" action="{{route('member.checkout.store')}}" id="orderForm" data-items-url="{{route('member.checkout.items')}}" data-summary-url="{{route('member.checkout.summary')}}"
        data-errors="{{json_encode($errors->toArray(), JSON_UNESCAPED_UNICODE)}}" data-text-sending="{{__('Placing your order…')}}" data-text-expired="{{__('This page was open too long. Please reload it and try again.')}}"
        data-text-send-failed="{{__('Could not send the order. What you filled in is still here, so you can press again.')}}" data-text-slip-big="{{__('The slip is larger than 5MB. Please choose a smaller image.')}}"
        data-text-busy="{{__('Calculating the latest total…')}}" data-text-done="{{__('The total is up to date')}}" data-text-failed="{{__('Could not calculate the total.')}}" data-text-retry="{{__('Try again')}}">
        @csrf
        <div class="row g-4">
            <div class="col-lg-7">
                <div class="bg-white rounded-4 shadow-sm p-4 mb-4" id="orderProducts">
                    <h3 class="fs-5 fw-bold mb-3">{{__('Choose products')}}</h3>
                    @if($cart->items->isNotEmpty())
                    <ul class="pick-list list-unstyled mb-0">
                        @foreach($cart->items as $item)@continue(! $item->product) @include('member._order_product', ['product' => $item->product, 'quantity' => $item->quantity, 'available' => $item->available()])@endforeach
                    </ul>
                    @endif
                    @if($products->isNotEmpty())
                    <details @if($cart->items->isEmpty()) open @endif>
                        <summary>{{$cart->items->isEmpty() ? __('All Products') : __('Add other products')}}</summary>
                        @foreach($products->groupBy('category_id') as $group)
                        <h4 class="fs-6 fw-bold mt-3">{{$group->first()->category?->display_name}}</h4>
                        <ul class="pick-list list-unstyled mb-0">
                            @foreach($group as $product) @include('member._order_product', ['quantity' => 0, 'available' => (int) $product->inventory->quantity])@endforeach
                        </ul>
                        @endforeach
                    </details>
                    @endif
                </div>
                <div class="bg-white rounded-4 shadow-sm p-4 mb-4">
                    <h5 class="fw-bold mb-3"><i class="bi bi-truck me-2 text-danger"></i>{{__('Shipping Name and Address')}}</h5>
                    @if(isset($addresses) && $addresses->count())
                    <div class="mb-3">
                        <label class="form-label fw-bold">{{__('Choose address from My Account')}}</label>
                        <select class="form-select rounded-pill" id="savedAddressSelect">
                            <option value="">{{__('-- Enter new address --')}}</option>
                            @foreach($addresses as $addr)
                            <option value="{{$addr->id}}" @selected(optional($defaultAddress)->id===$addr->id)
                                data-recipient="{{$addr->recipient_name}}" data-phone="{{$addr->phone}}" data-address="{{$addr->address}}"
                                data-province="{{$addr->province}}" data-district="{{$addr->district}}" data-subdistrict="{{$addr->subdistrict}}" data-postal="{{$addr->postal_code}}">
                                {{$addr->recipient_name}} | {{$addr->phone}} | {{$addr->address}} {{$addr->subdistrict}} {{$addr->district}} {{$addr->province}} {{$addr->postal_code}} @if($addr->is_default)({{__('Default')}})@endif
                            </option>
                            @endforeach
                        </select>
                        <div class="form-text">{{__('To add or edit addresses, go to')}} <a href="{{route('member.profile')}}#address">{{__('My Account')}}</a></div>
                    </div>
                    @elseif(auth()->check())
                    <div class="alert alert-warning rounded-4">{{__('No saved address. You can enter a new one below or add a permanent address at')}} <a href="{{route('member.profile')}}#address">{{__('My Account')}}</a></div>
                    @endif
                    <div class="row g-3" data-thai-address id="checkoutAddressBox">
                        <div class="col-md-6"><label class="form-label">{{__('Recipient Name')}}</label><input id="recipientName" class="form-control rounded-pill" name="recipient_name" value="{{old('recipient_name',optional($defaultAddress)->recipient_name ?? auth()->user()?->name)}}" required></div>
                        <div class="col-md-6"><label class="form-label">{{__('Phone')}}</label><input id="recipientPhone" class="form-control rounded-pill" name="phone" value="{{old('phone',optional($defaultAddress)->phone ?? auth()->user()?->phone)}}" required inputmode="numeric" pattern="[0-9]{9,10}" maxlength="10" oninput="this.value=this.value.replace(/[^0-9]/g,'').slice(0,10)"></div>
                        <div class="col-12"><label class="form-label">{{__('Address / House No. / Village / Alley / Road')}}</label><textarea id="recipientAddress" class="form-control rounded-4" name="address" rows="3" required>{{old('address',optional($defaultAddress)->address ?? auth()->user()?->address)}}</textarea></div>
                        <div class="col-md-3"><label class="form-label">{{__('Province')}}</label><select id="recipientProvince" class="form-select rounded-pill" name="province" data-province data-value="{{old('province',optional($defaultAddress)->province)}}" required></select></div>
                        <div class="col-md-3"><label class="form-label">{{__('District')}}</label><select id="recipientDistrict" class="form-select rounded-pill" name="district" data-district data-value="{{old('district',optional($defaultAddress)->district)}}" required></select></div>
                        <div class="col-md-3"><label class="form-label">{{__('Subdistrict')}}</label><select id="recipientSubdistrict" class="form-select rounded-pill" name="subdistrict" data-subdistrict data-value="{{old('subdistrict',optional($defaultAddress)->subdistrict)}}" required></select></div>
                        <div class="col-md-3"><label class="form-label">{{__('Postal Code')}}</label><input id="recipientPostal" class="form-control rounded-pill bg-light" name="postal_code" data-postal data-value="{{old('postal_code',optional($defaultAddress)->postal_code)}}" readonly required></div>
                    </div>
                </div>

                @if($summary['vat_rate'] > 0)
                <div class="bg-white rounded-4 shadow-sm p-4 mb-4">
                    <h5 class="fw-bold mb-3"><i class="bi bi-file-earmark-text me-2 text-danger"></i>{{__('Tax Invoice Information')}}</h5>
                    <div class="form-check form-switch mb-3">
                        <input class="form-check-input" type="checkbox" role="switch" id="needsTaxInvoice" name="needs_tax_invoice" value="1" @checked(old('needs_tax_invoice'))>
                        <label class="form-check-label fw-bold" for="needsTaxInvoice">{{__('I need a tax invoice / receipt with tax ID')}}</label>
                    </div>
                    <div id="taxInvoiceBox" class="row g-3" style="display:none">
                        <div class="col-md-6"><label class="form-label">{{__('Taxpayer Name')}}</label><input class="form-control rounded-pill" name="customer_tax_name" value="{{old('customer_tax_name', auth()->user()?->name)}}" placeholder="{{__('Individual or company name')}}"></div>
                        <div class="col-md-6"><label class="form-label">{{__('Tax ID')}}</label><input class="form-control rounded-pill" name="customer_tax_id" value="{{old('customer_tax_id')}}" placeholder="{{__('13 digits')}}" maxlength="13" minlength="13" inputmode="numeric" pattern="[0-9]{13}" oninput="this.value=this.value.replace(/[^0-9]/g,'').slice(0,13)"></div>
                        <div class="col-12"><label class="form-label">{{__('Tax Invoice Address')}}</label><textarea class="form-control rounded-4" name="customer_tax_address" rows="3" placeholder="{{__('Address for tax invoice')}}">{{old('customer_tax_address')}}</textarea><div class="form-text">{{__('If left blank, the shipping address will be used on the receipt.')}}</div></div>
                    </div>
                </div>
                @endif
                <div class="bg-white rounded-4 shadow-sm p-4">
                    <h5 class="fw-bold mb-3"><i class="bi bi-credit-card me-2 text-danger"></i>{{__('Payment Method')}}</h5>
                    <div id="orderPayment">@include('member._order_payment')</div>
                </div>
            </div>
            <div class="col-lg-5">
                <div class="bg-white rounded-4 shadow-sm p-4 sticky-top checkout-summary-card" style="top:100px">
                    <h3 class="fs-5 fw-bold mb-3">{{__('Order Summary')}}</h3>
                    <div id="orderAlert" role="alert" tabindex="-1" hidden></div>
                    <div id="orderSummary">@include('member._order_summary')</div>
                    <p class="small mt-2 mb-0" id="summaryStatus" role="status" aria-live="polite"></p>
                    <a class="d-inline-block mt-3" href="{{route('member.cart')}}">{{__('Shopping Cart')}}</a>
                </div>
            </div>
        </div>
    </form>
</div>
<style>.field-error,#orderAlert{color:#8f2925;font-weight:600}.field-error{margin:6px 0 0;font-size:.95rem}#orderAlert{border:2px solid var(--brand);border-radius:12px;padding:12px;margin-bottom:12px}#orderForm [aria-invalid=true]{border-color:#b23a35;border-width:2px}@media(max-width:575.98px){body:has(.js-place-order-btn){padding-bottom:96px}}.payment-card{border:1px solid #e2e8f0;border-radius:18px;padding:1rem;background:#fff;font-weight:700;cursor:pointer}.payment-card:hover{border-color:var(--brand);background:#fff7f7}.bank-transfer-card{background:linear-gradient(135deg,#eefaf2,#ffffff);border:1px solid #bfe6ce}.bank-icon{width:56px;height:56px;border-radius:14px;background:var(--green);color:#fff;font-size:1.6rem;display:flex;align-items:center;justify-content:center;flex:none}.promptpay-wait{display:grid;place-content:center;width:min(300px,100%);aspect-ratio:1;margin:0 auto;padding:1.5rem;border:2px dashed var(--brand);border-radius:12px;color:var(--text)}.promptpay-wait[hidden]{display:none}.pick-row{display:grid;grid-template-columns:56px minmax(0,1fr) auto;gap:12px;align-items:center;padding:10px 0;border-bottom:1px solid #e5ddd0}.pick-row img{width:56px;height:56px;object-fit:cover;border-radius:10px}.pick-name b,.pick-name span{display:block}.pick-step{display:flex;border:1px solid #aeb7c1;border-radius:10px;overflow:hidden}.pick-step button{width:44px;height:44px;border:0;background:none;font-size:20px}.pick-step input{width:52px;height:44px;border:0;text-align:center;appearance:textfield}.pick-step input::-webkit-inner-spin-button{appearance:none}#orderProducts summary{min-height:44px;display:flex;align-items:center;font-weight:700;cursor:pointer}.order-lines li{display:flex;justify-content:space-between;gap:12px;padding:7px 0}.order-lines b{font-variant-numeric:tabular-nums;white-space:nowrap}.order-total{border-top:2px solid var(--text);margin-top:6px;font-size:1.3rem;font-weight:700}.bank-number{letter-spacing:.5px;color:var(--green);overflow-wrap:anywhere}</style>
@endsection
@push('scripts')
<script src="{{asset('js/thai-address.js')}}"></script>
<script src="{{asset('js/order-page.js')}}?v={{filemtime(public_path('js/order-page.js'))}}"></script>
@endpush
