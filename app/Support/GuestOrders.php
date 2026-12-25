<?php

namespace App\Support;

use App\Models\Order;
use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Who may open an order that has no account, and how many such orders one person can place. */
class GuestOrders
{
    public static function allow(Order $order): void
    {
        session(['guest_orders' => array_values(array_unique([...session('guest_orders', []), $order->id]))]);
    }

    /** Null for a missing order and for someone else's order alike, so callers cannot tell them apart. */
    public static function openable(string $orderNumber): ?Order
    {
        return Order::whereNull('user_id')
            ->whereIn('id', session('guest_orders', []))
            ->where('order_number', $orderNumber)
            ->first();
    }

    /** The order this session has just placed, for a repeated press of the order button. */
    public static function justPlaced(): ?Order
    {
        $token = session('guest_token');

        return $token
            ? Order::whereNull('user_id')->where('guest_token', $token)->where('created_at', '>=', now()->subMinutes(10))->latest('id')->first()
            : null;
    }

    /** One order at a time per phone, so simultaneous requests cannot slip past the daily limit. */
    public static function onePerPhone(string $phone, Closure $place): mixed
    {
        try {
            return Cache::lock('guest-order:'.$phone, 30)->block(10, $place);
        } catch (LockTimeoutException) {
            throw ValidationException::withMessages(['phone' => 'ระบบกำลังบันทึกออเดอร์ของเบอร์นี้อยู่ กรุณารอสักครู่แล้วลองใหม่']);
        }
    }

    public static function enforceLimits(string $phone): void
    {
        $fromPhone = Order::whereNull('user_id')->where('guest_phone', $phone)->where('created_at', '>', now()->subDay())->count();
        if ($fromPhone >= config('guest_orders.orders_per_phone_per_day')
            || RateLimiter::tooManyAttempts(self::deviceKey(), config('guest_orders.orders_per_device_per_day'))
            || RateLimiter::tooManyAttempts(self::ipKey(), config('guest_orders.orders_per_ip_per_hour'))) {
            throw ValidationException::withMessages(['phone' => 'สั่งซื้อครบจำนวนที่กำหนดแล้ว กรุณาลองใหม่ภายหลัง หรือเข้าสู่ระบบ/ติดต่อไร่']);
        }
    }

    public static function countOrder(): void
    {
        RateLimiter::hit(self::deviceKey(), 86400);
        RateLimiter::hit(self::ipKey(), 3600);
    }

    private static function deviceKey(): string
    {
        $device = request()->cookie('guest_device') ?: session('guest_device');
        if (! is_string($device) || ! Str::isUuid($device)) {
            $device = (string) Str::uuid();
        }
        session(['guest_device' => $device]);
        Cookie::queue('guest_device', $device, 60 * 24 * 365);

        return 'guest-order-device:'.$device;
    }

    private static function ipKey(): string
    {
        return 'guest-order-ip:'.request()->ip();
    }
}
