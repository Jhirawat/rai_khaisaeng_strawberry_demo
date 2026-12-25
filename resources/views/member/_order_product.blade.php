<li data-product="{{$product->id}}" @class(['pick', 'chosen' => $quantity > 0])>
    <b>{{$product->display_name}}</b>
    <span data-price>฿{{number_format($product->price, 2)}} · {{__(':count left', ['count' => $available])}}</span>
    <div class="pick-step">
        <button type="button" data-step="-1" aria-label="{{__('Decrease')}} {{$product->display_name}}">−</button>
        <input type="number" inputmode="numeric" min="0" max="{{max($available, $quantity)}}" value="{{$quantity}}" data-quantity aria-label="{{__('Quantity')}} {{$product->display_name}}">
        <button type="button" data-step="1" aria-label="{{__('Increase')}} {{$product->display_name}}">+</button>
    </div>
</li>
