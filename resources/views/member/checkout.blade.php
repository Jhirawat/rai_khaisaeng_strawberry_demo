@extends('layouts.app')
@section('title', __('Order products').' | '.__('Rai Khaisaeng Strawberry Farm'))
@push('styles')
<link rel="stylesheet" href="{{asset('css/order-page.css')}}?v={{filemtime(public_path('css/order-page.css'))}}">
@endpush
@section('content')
<div class="container order-page">
    <h1>{{__('Order products')}}</h1>
    @guest<p>{{__('Order right away. No account needed.')}} <a href="{{route('login')}}">{{__('Have an account? Login')}}</a></p>@endguest
    @if($errors->any())<noscript><ul class="order-alert">@foreach($errors->all() as $error)<li>{{$error}}</li>@endforeach</ul></noscript>@endif

    <form method="post" enctype="multipart/form-data" action="{{route('member.checkout.store')}}" id="orderForm" data-items-url="{{route('member.checkout.items')}}" data-summary-url="{{route('member.checkout.summary')}}"
        data-errors="{{json_encode($errors->toArray(), JSON_UNESCAPED_UNICODE)}}" data-text-sending="{{__('Placing your order…')}}" data-text-expired="{{__('This page was open too long. Please reload it and try again.')}}"
        data-text-send-failed="{{__('Could not send the order. What you filled in is still here, so you can press again.')}}" data-text-slip-big="{{__('The slip is larger than 5MB. Please choose a smaller image.')}}"
        data-text-busy="{{__('Calculating the latest total…')}}" data-text-done="{{__('The total is up to date')}}" data-text-failed="{{__('Could not calculate the total.')}}" data-text-retry="{{__('Try again')}}">
        @csrf
        <div class="order-main">
            <section class="order-card" id="orderProducts" aria-labelledby="productsTitle">
                <h2 id="productsTitle">{{__('Choose products')}}</h2>
                @if($cart->items->isNotEmpty())
                <ul class="pick-list">
                    @foreach($cart->items as $item)
                    @continue(! $item->product)
                    @include('member._order_product', ['product' => $item->product, 'quantity' => $item->quantity, 'available' => $item->available()])
                    @endforeach
                </ul>
                @endif
                @if($products->isNotEmpty())
                <details @if($cart->items->isEmpty()) open @endif>
                    <summary>{{$cart->items->isEmpty() ? __('All Products') : __('Add other products')}}</summary>
                    @foreach($products->groupBy('category_id') as $group)
                    <h3>{{$group->first()->category?->display_name}}</h3>
                    <ul class="pick-list">
                        @foreach($group as $product)
                        @include('member._order_product', ['quantity' => 0, 'available' => (int) $product->inventory->quantity])
                        @endforeach
                    </ul>
                    @endforeach
                </details>
                @elseif($cart->items->isEmpty())
                <p>{{__('No products are available right now.')}}</p>
                @endif
            </section>

            <section class="order-card" aria-labelledby="addressTitle">
                <h2 id="addressTitle">{{__('Shipping Name and Address')}}</h2>
                @if($addresses->isNotEmpty())
                <label for="savedAddressSelect">{{__('Choose address from My Account')}}</label>
                <select id="savedAddressSelect">
                    <option value="">{{__('-- Enter new address --')}}</option>
                    @foreach($addresses as $addr)
                    <option value="{{$addr->id}}" @selected(! old('address') && $defaultAddress?->id === $addr->id)
                        data-recipient="{{$addr->recipient_name}}" data-phone="{{$addr->phone}}" data-address="{{$addr->address}}"
                        data-province="{{$addr->province}}" data-district="{{$addr->district}}" data-subdistrict="{{$addr->subdistrict}}" data-postal="{{$addr->postal_code}}">{{$addr->recipient_name}} | {{$addr->phone}} | {{$addr->address}} {{$addr->subdistrict}} {{$addr->district}} {{$addr->province}} {{$addr->postal_code}}@if($addr->is_default) ({{__('Default')}})@endif</option>
                    @endforeach
                </select>
                @endif
                @auth<p class="order-hint">{{__('To add or edit addresses, go to')}} <a href="{{route('member.profile')}}#address">{{__('My Account')}}</a></p>@endauth
                <div class="order-fields" data-thai-address id="checkoutAddressBox">
                    <div><label for="recipientName">{{__('Recipient Name')}}</label><input id="recipientName" name="recipient_name" autocomplete="name" maxlength="255" value="{{old('recipient_name', $defaultAddress?->recipient_name ?? auth()->user()?->name)}}" required></div>
                    <div><label for="recipientPhone">{{__('Phone')}}</label><input id="recipientPhone" name="phone" type="tel" autocomplete="tel-national" inputmode="numeric" maxlength="10" value="{{old('phone', $defaultAddress?->phone ?? auth()->user()?->phone)}}" required></div>
                    <div class="wide"><label for="recipientAddress">{{__('Address / House No. / Village / Alley / Road')}}</label><textarea id="recipientAddress" name="address" autocomplete="street-address" rows="2" maxlength="1000" required>{{old('address', $defaultAddress?->address ?? auth()->user()?->address)}}</textarea></div>
                    <div><label for="recipientProvince">{{__('Province')}}</label><select id="recipientProvince" name="province" data-province data-value="{{old('province', $defaultAddress?->province)}}" required></select></div>
                    <div><label for="recipientDistrict">{{__('District')}}</label><select id="recipientDistrict" name="district" data-district data-value="{{old('district', $defaultAddress?->district)}}" required></select></div>
                    <div><label for="recipientSubdistrict">{{__('Subdistrict')}}</label><select id="recipientSubdistrict" name="subdistrict" data-subdistrict data-value="{{old('subdistrict', $defaultAddress?->subdistrict)}}" required></select></div>
                    <div><label for="recipientPostal">{{__('Postal Code')}}</label><input id="recipientPostal" name="postal_code" data-postal data-value="{{old('postal_code', $defaultAddress?->postal_code)}}" readonly required></div>
                </div>
            </section>

            @if($summary['vat_rate'] > 0)
            <section class="order-card" aria-labelledby="taxTitle">
                <h2 id="taxTitle">{{__('Tax Invoice Information')}}</h2>
                <label class="order-check"><input type="checkbox" id="needsTaxInvoice" name="needs_tax_invoice" value="1" @checked(old('needs_tax_invoice'))> {{__('I need a tax invoice / receipt with tax ID')}}</label>
                <div id="taxInvoiceBox" class="order-fields" @if(! old('needs_tax_invoice')) hidden @endif>
                    <div><label for="taxName">{{__('Taxpayer Name')}}</label><input id="taxName" name="customer_tax_name" maxlength="255" value="{{old('customer_tax_name', auth()->user()?->name)}}"></div>
                    <div><label for="taxId">{{__('Tax ID')}} ({{__('13 digits')}})</label><input id="taxId" name="customer_tax_id" inputmode="numeric" maxlength="13" value="{{old('customer_tax_id')}}"></div>
                    <div class="wide"><label for="taxAddress">{{__('Tax Invoice Address')}}</label><textarea id="taxAddress" name="customer_tax_address" rows="2" maxlength="1000">{{old('customer_tax_address')}}</textarea><p class="order-hint">{{__('If left blank, the shipping address will be used on the receipt.')}}</p></div>
                </div>
            </section>
            @endif
        </div>

        <section class="order-card" aria-labelledby="summaryTitle">
            <h2 id="summaryTitle">{{__('Order Summary')}}</h2>
            <div id="orderAlert" class="order-alert" role="alert" tabindex="-1" hidden></div>
            <div id="orderSummary">@include('member._order_summary')</div>
            <p class="order-hint" id="summaryStatus" role="status"></p>
            <div id="orderPayment">@include('member._order_payment')</div>
        </section>
    </form>
</div>
@endsection
@push('scripts')
<script src="{{asset('js/thai-address.js')}}"></script>
<script src="{{asset('js/order-page.js')}}?v={{filemtime(public_path('js/order-page.js'))}}"></script>
@endpush
