<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Support\GuestOrders;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

class GuestOrderController extends Controller
{
    public function track()
    {
        return view('shop.track');
    }

    public function find(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'order_number' => 'required|string|max:50',
            'phone' => 'required|string|max:20',
        ], [
            'order_number.required' => 'กรุณากรอกเลขออเดอร์',
            'phone.required' => 'กรุณากรอกเบอร์โทร',
        ]);
        $number = strtoupper(trim($data['order_number']));
        $phone = preg_replace('/\D+/', '', $data['phone']);

        // Counted by what was typed, so the limit says nothing about whether the order exists.
        $limits = [
            'track-ip:'.$request->ip() => config('guest_orders.track_attempts_per_ip'),
            'track-order:'.sha1($number) => config('guest_orders.track_attempts_per_order'),
        ];
        foreach ($limits as $key => $max) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                return $this->refuse('ลองหลายครั้งเกินไป กรุณารอ '.config('guest_orders.track_window_minutes').' นาทีแล้วลองใหม่');
            }
        }

        $order = Order::whereNull('user_id')->where('order_number', $number)->where('guest_phone', $phone)->first();
        if (! $order) {
            foreach (array_keys($limits) as $key) {
                RateLimiter::hit($key, config('guest_orders.track_window_minutes') * 60);
            }

            return $this->refuse('ไม่พบออเดอร์ที่ตรงกับเลขออเดอร์และเบอร์โทรนี้ ถ้าสั่งด้วยบัญชีสมาชิก กรุณาเข้าสู่ระบบ');
        }
        GuestOrders::allow($order);

        return redirect()->route('guest.orders.show', $order->order_number);
    }

    public function show(string $number)
    {
        $order = GuestOrders::openable($number);
        if (! $order) {
            return self::askAgain();
        }
        $order->load('items', 'payment', 'shipment');

        return response()->view('member.order_show', compact('order'))->header('Cache-Control', 'no-store, private');
    }

    public static function askAgain(): RedirectResponse
    {
        return redirect()->route('guest.orders.track')->with('error', 'กรอกเลขออเดอร์และเบอร์โทรเพื่อเปิดดูออเดอร์');
    }

    private function refuse(string $message): RedirectResponse
    {
        return redirect()->route('guest.orders.track')->withErrors(['order_number' => $message])->withInput(request()->only('order_number'));
    }
}
