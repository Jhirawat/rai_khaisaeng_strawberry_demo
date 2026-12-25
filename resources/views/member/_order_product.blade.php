<li class="pick-row" data-product="{{$product->id}}">
    <img src="{{$product->primary_image_url}}" alt="" width="56" height="56" loading="lazy">
    <div class="pick-name"><b>{{$product->display_name}}</b><span data-price>฿{{number_format($product->price, 2)}} · {{__(':count left', ['count' => $available])}}</span></div>
    <div class="pick-step">
        <button type="button" data-step="-1" aria-label="{{__('Decrease')}} {{$product->display_name}}">−</button>
        <input type="number" inputmode="numeric" min="0" max="{{max($available, $quantity)}}" value="{{$quantity}}" data-quantity aria-label="{{__('Quantity')}} {{$product->display_name}}">
        <button type="button" data-step="1" aria-label="{{__('Increase')}} {{$product->display_name}}">+</button>
    </div>
</li>
