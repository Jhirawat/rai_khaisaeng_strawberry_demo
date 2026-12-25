<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Order extends Model
{
    protected $fillable = [
        'user_id', 'guest_token', 'guest_name', 'guest_phone', 'order_number', 'status', 'payment_status', 'subtotal', 'shipping_fee', 'vat_amount', 'vat_rate', 'before_vat_amount', 'withholding_tax_amount', 'shipping_rule_note', 'total', 'shipping_address_snapshot', 'needs_tax_invoice', 'customer_tax_id', 'customer_tax_name', 'customer_tax_address', 'expires_at', 'ordered_at', 'cancelled_at', 'stock_returned_at',
    ];

    protected $hidden = ['guest_token'];

    protected $casts = [
        'expires_at' => 'datetime',
        'ordered_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'stock_returned_at' => 'datetime',
        'subtotal' => 'decimal:2',
        'shipping_fee' => 'decimal:2',
        'vat_amount' => 'decimal:2',
        'vat_rate' => 'decimal:2',
        'before_vat_amount' => 'decimal:2',
        'withholding_tax_amount' => 'decimal:2',
        'total' => 'decimal:2',
    ];

    public static function generateOrderNumber(): string
    {
        do {
            $number = 'MYH'.now()->format('YmdHis').strtoupper(Str::random(6));
        } while (self::where('order_number', $number)->exists());

        return $number;
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function getCustomerNameAttribute(): string
    {
        return $this->user?->name ?? $this->guest_name ?? '-';
    }

    public function items()
    {
        return $this->hasMany(OrderItem::class);
    }

    public function payment()
    {
        return $this->hasOne(Payment::class);
    }

    public function shipment()
    {
        return $this->hasOne(Shipment::class);
    }

    /** As recorded when the order was placed, never from the current setting. */
    public function hasVat(): bool
    {
        return $this->vat_rate !== null;
    }

    public function canIssueReceipt(): bool
    {
        // Fulfillment-based policy, not proof of collection. Delivered COD receipts
        // remain available even for legacy pending/rejected payment records.
        return in_array($this->status, ['paid', 'preparing', 'packed', 'shipped', 'delivered'], true)
            || in_array($this->payment_status, ['approved', 'paid'], true);
    }

    public static function statusLabels(): array
    {
        return app()->getLocale() === 'en'
            ? [
                'pending_payment' => 'Pending Payment',
                'confirmed' => 'Confirmed',
                'paid' => 'Paid',
                'preparing' => 'Preparing',
                'packed' => 'Packed',
                'shipped' => 'Shipping',
                'delivered' => 'Delivered',
                'delivery_failed' => 'Delivery Failed',
                'cancelled' => 'Cancelled',
            ]
            : [
                'pending_payment' => 'รอชำระเงิน',
                'confirmed' => 'ยืนยันแล้ว',
                'paid' => 'ชำระเงินแล้ว',
                'preparing' => 'เตรียมสินค้า',
                'packed' => 'จัดเสร็จแล้ว',
                'shipped' => 'กำลังจัดส่ง',
                'delivered' => 'จัดส่งแล้ว',
                'delivery_failed' => 'จัดส่งไม่สำเร็จ',
                'cancelled' => 'ยกเลิก',
            ];
    }

    public static function paymentStatusLabels(): array
    {
        return app()->getLocale() === 'en'
            ? [
                'pending' => 'Pending',
                'approved' => 'Approved',
                'rejected' => 'Rejected',
                'paid' => 'Paid',
            ]
            : [
                'pending' => 'รอตรวจสอบ',
                'approved' => 'อนุมัติแล้ว',
                'rejected' => 'ถูกปฏิเสธ',
                'paid' => 'ชำระแล้ว',
            ];
    }

    public function getStatusLabelAttribute(): string
    {
        return self::statusLabels()[$this->status] ?? (string) $this->status;
    }

    public function getPaymentStatusLabelAttribute(): string
    {
        return self::paymentStatusLabels()[$this->payment_status] ?? (string) $this->payment_status;
    }

    public function getStatusBadgeClassAttribute(): string
    {
        return [
            'pending_payment' => 'text-bg-warning',
            'confirmed' => 'text-bg-primary',
            'paid' => 'text-bg-success',
            'preparing' => 'text-bg-info',
            'packed' => 'text-bg-secondary',
            'shipped' => 'text-bg-primary',
            'delivered' => 'text-bg-success',
            'delivery_failed' => 'text-bg-danger',
            'cancelled' => 'text-bg-dark',
        ][$this->status] ?? 'text-bg-light';
    }

    public function getPaymentStatusBadgeClassAttribute(): string
    {
        return [
            'pending' => 'text-bg-warning',
            'approved' => 'text-bg-success',
            'paid' => 'text-bg-success',
            'rejected' => 'text-bg-danger',
        ][$this->payment_status] ?? 'text-bg-light';
    }
}
