@if($cart->items->isEmpty())
<p class="mb-0">{{__('Choose products first')}}</p>
@else
<ul class="order-lines list-unstyled mb-0">
    @foreach($cart->items as $item)
    <li>
        <span>{{$item->product?->display_name ?? __('Product no longer sold')}} × {{$item->quantity}}@if($item->available() < $item->quantity)<strong class="d-block text-danger">{{$item->available() > 0 ? __('Only :count left. Please reduce the quantity.', ['count' => $item->available()]) : __('Sold out. Please remove it.')}}</strong><button type="button" class="btn btn-outline-brand" data-remove="{{$item->product_id}}">{{__('Remove')}}</button>@endif</span>
        <b>฿{{number_format($item->price * $item->quantity, 2)}}</b>
    </li>
    @endforeach
    @if($summary['vat_rate'] > 0)
    <li><span>{{__('Amount before VAT')}}</span><span>฿{{number_format($summary['before_vat'], 2)}}</span></li>
    <li><span>VAT {{$summary['vat_rate']}}%</span><span>฿{{number_format($summary['vat'], 2)}}</span></li>
    @endif
    <li><span>{{__('Subtotal')}}</span><b>฿{{number_format($summary['subtotal'], 2)}}</b></li>
    <li><span>{{__('Shipping Fee')}}<small class="d-block">{{$summary['shipping_note']}}</small></span><b>฿{{number_format($summary['shipping'], 2)}}</b></li>
    @if($summary['withholding'] > 0)<li><span>{{__('Withholding Tax')}}</span><span>฿{{number_format($summary['withholding'], 2)}}</span></li>@endif
    <li class="order-total"><span>{{__('Grand Total')}}</span><b>฿{{number_format($summary['grand_total'], 2)}}</b></li>
</ul>
@endif
@if($canOrder)<input type="hidden" name="cart_key" value="{{$cartKey}}"><div class="checkout-submit-wrap sticky-mobile-checkout"><button class="btn btn-brand btn-lg w-100 js-place-order-btn">{{__('Place Order')}}</button></div>@endif
