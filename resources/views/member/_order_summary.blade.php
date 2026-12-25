@if($cart->items->isEmpty())
<p>{{__('Choose products first')}}</p>
@else
<ul class="order-lines">
    @foreach($cart->items as $item)
    <li>
        <span>{{$item->product?->display_name ?? __('Product no longer sold')}} × {{$item->quantity}}
            @if($item->available() < $item->quantity)
            <strong class="order-problem">{{$item->available() > 0 ? __('Only :count left. Please reduce the quantity.', ['count' => $item->available()]) : __('Sold out. Please remove it.')}}</strong>
            <button type="button" class="order-plain" data-remove="{{$item->product_id}}">{{__('Remove')}}</button>
            @endif
        </span>
        <b>฿{{number_format($item->price * $item->quantity, 2)}}</b>
    </li>
    @endforeach
    @if($summary['vat_rate'] > 0)
    <li><span>{{__('Amount before VAT')}}</span><span>฿{{number_format($summary['before_vat'], 2)}}</span></li>
    <li><span>VAT {{$summary['vat_rate']}}%</span><span>฿{{number_format($summary['vat'], 2)}}</span></li>
    @endif
    @if($summary['withholding'] > 0)
    <li><span>{{__('Withholding Tax')}}</span><span>฿{{number_format($summary['withholding'], 2)}}</span></li>
    @endif
    @if($province)
    <li><span>{{__('Shipping Fee')}} <small>{{$summary['shipping_note']}}</small></span><b>฿{{number_format($summary['shipping'], 2)}}</b></li>
    <li class="order-total"><span>{{__('Grand Total')}}</span><b>฿{{number_format($summary['grand_total'], 2)}}</b></li>
    @else
    <li><span>{{__('Subtotal')}}</span><b>฿{{number_format($summary['subtotal'], 2)}}</b></li>
    <li><span>{{__('Shipping Fee')}}</span><span>{{__('Choose a province to see it')}}</span></li>
    @endif
</ul>
@endif
