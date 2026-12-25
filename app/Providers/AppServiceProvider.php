<?php

namespace App\Providers;

use App\Models\Cart;
use App\Models\User;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Railway / Proxy deploy: บังคับ URL ที่ Laravel สร้างให้เป็น https เพื่อไม่ให้ Chrome ขึ้น Send anyway
        if (app()->environment('production') || str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        Event::listen(fn (Login $event) => $event->user instanceof User ? Cart::moveGuestCartTo($event->user) : null);
        RateLimiter::for('guest-checkout', fn (Request $request) => $request->user() ? Limit::none() : Limit::perMinute(10)->by($request->ip())
            ->response(fn (Request $request) => $request->expectsJson()
                ? response()->json(['message' => 'กดบ่อยเกินไป กรุณารอ 1 นาทีแล้วลองใหม่'], 429)
                : back()->withInput($request->except('slip'))->with('error', 'กดบ่อยเกินไป กรุณารอ 1 นาทีแล้วลองใหม่')));

        if (class_exists(\SocialiteProviders\Manager\SocialiteWasCalled::class)
            && class_exists(\SocialiteProviders\Line\Provider::class)) {
            Event::listen(function (\SocialiteProviders\Manager\SocialiteWasCalled $event) {
                $event->extendSocialite('line', \SocialiteProviders\Line\Provider::class);
            });
        }
    }
}
