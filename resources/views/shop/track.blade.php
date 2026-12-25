@extends('layouts.app')
@section('title', __('Track your order'))
@section('content')
<div class="container">
    <div class="bg-white rounded-4 shadow-sm p-4 mx-auto" style="max-width:520px">
        <h1 class="fw-bold fs-3 mb-1">{{__('Track your order')}}</h1>
        <p class="text-muted">{{__('Use the order number and the phone number given with the order. No account needed.')}}</p>
        <form method="post" action="{{route('guest.orders.find')}}" onsubmit="this.querySelector('button').disabled=true">
            @csrf
            <div class="mb-3">
                <label class="form-label fw-bold" for="orderNumber">{{__('Order number')}}</label>
                <input id="orderNumber" class="form-control rounded-pill @error('order_number') is-invalid @enderror" name="order_number" value="{{old('order_number')}}" maxlength="50" autocomplete="off" autocapitalize="characters" placeholder="MYH…" required @error('order_number') aria-describedby="orderNumberError" @enderror>
                @error('order_number')<div id="orderNumberError" class="invalid-feedback">{{$message}}</div>@enderror
            </div>
            <div class="mb-4">
                <label class="form-label fw-bold" for="orderPhone">{{__('Phone')}}</label>
                <input id="orderPhone" class="form-control rounded-pill @error('phone') is-invalid @enderror" name="phone" type="tel" inputmode="numeric" maxlength="20" autocomplete="tel" required>
                @error('phone')<div class="invalid-feedback">{{$message}}</div>@enderror
            </div>
            <button class="btn btn-brand btn-lg rounded-pill w-100">{{__('View order')}}</button>
        </form>
        @guest<p class="text-muted small mt-3 mb-0">{{__('Ordered with an account?')}} <a href="{{route('login')}}">{{__('Login')}}</a></p>@endguest
    </div>
</div>
@endsection
