<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CartItem extends Model
{
    protected $fillable = ['cart_id', 'product_id', 'quantity', 'price'];

    public function cart()
    {
        return $this->belongsTo(Cart::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    /** Pieces that can be bought now: none once the product is off sale or deleted. */
    public function available(): int
    {
        return $this->product?->status === 'active' ? (int) $this->product->inventory?->quantity : 0;
    }
}
