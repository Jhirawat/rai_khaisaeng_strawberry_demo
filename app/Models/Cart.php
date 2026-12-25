<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Cart extends Model
{
    protected $fillable = ['user_id', 'guest_token'];

    protected $hidden = ['guest_token'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function items()
    {
        return $this->hasMany(CartItem::class);
    }

    /** Read again on every call, so a category ticked a moment ago already counts. */
    public function hasFreshGoods(): bool
    {
        return $this->items()->whereHas('product', fn ($product) => $product->withTrashed()->whereRelation('category', 'is_fresh', true))->exists();
    }

    /** The cart of the signed-in member, or of this browser session. */
    public static function current(): ?self
    {
        if (auth()->check()) {
            return static::where('user_id', auth()->id())->first();
        }
        $token = session('guest_token');

        return $token ? static::whereNull('user_id')->where('guest_token', $token)->first() : null;
    }

    public static function currentOrCreate(): self
    {
        if (auth()->check()) {
            return static::firstOrCreate(['user_id' => auth()->id()]);
        }
        // The token stays in the server-side session; it is never sent to the browser.
        if (! session('guest_token')) {
            session(['guest_token' => Str::random(64)]);
        }

        return static::firstOrCreate(['guest_token' => session('guest_token')]);
    }

    public function isMine(): bool
    {
        return $this->is(static::current());
    }

    /** Prices follow the shop, not the day the item was picked. True when any price moved. */
    public function useCurrentPrices(): bool
    {
        $changed = false;
        foreach ($this->items as $item) {
            if ($item->product && (float) $item->price !== (float) $item->product->price) {
                $item->update(['price' => $item->product->price]);
                $changed = true;
            }
        }

        return $changed;
    }

    /** Keeps what a visitor picked before signing in. */
    public static function moveGuestCartTo(User $user): void
    {
        $token = session()->pull('guest_token');
        if (! $token) {
            return;
        }
        DB::transaction(function () use ($token, $user): void {
            $guestCart = static::whereNull('user_id')->where('guest_token', $token)->lockForUpdate()->first();
            if (! $guestCart) {
                return;
            }
            $cart = static::firstOrCreate(['user_id' => $user->id]);
            foreach ($guestCart->items as $picked) {
                $item = $cart->items()->firstOrNew(['product_id' => $picked->product_id]);
                $item->quantity = min(999, (int) $item->quantity + $picked->quantity);
                $item->price = $picked->price;
                $item->save();
            }
            $guestCart->items()->delete();
            $guestCart->delete();
        });
    }
}
