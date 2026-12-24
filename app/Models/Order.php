<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    public const STATUSES = [
        'awaiting_payment' => 'در انتظار پرداخت',
        'payment_confirmed' => 'پرداخت تایید شده',
        'processing' => 'در حال پردازش',
        'preparing' => 'در حال آماده‌سازی',
        'ready_for_shipment' => 'آماده ارسال',
        'shipped' => 'ارسال شده',
        'delivered' => 'تحویل شده',
        'cancelled' => 'لغو شده',
        'return_requested' => 'درخواست مرجوعی',
        'returned' => 'مرجوع شده',
        'refund_pending' => 'در انتظار بازگشت وجه',
        'refunded' => 'بازگشت وجه انجام شد',
    ];

    public const TRANSITIONS = [
        'awaiting_payment' => ['payment_confirmed', 'cancelled'],
        'payment_confirmed' => ['processing', 'cancelled', 'refund_pending', 'refunded'],
        'processing' => ['preparing', 'cancelled', 'refund_pending'],
        'preparing' => ['ready_for_shipment', 'cancelled'],
        'ready_for_shipment' => ['shipped', 'cancelled'],
        'shipped' => ['delivered', 'return_requested'],
        'delivered' => ['return_requested', 'returned'],
        'return_requested' => ['returned', 'refund_pending', 'delivered', 'shipped'],
        'returned' => ['refund_pending', 'refunded'],
        'refund_pending' => ['refunded'],
        'cancelled' => ['refund_pending', 'refunded'],
        'refunded' => [],
    ];

    protected $fillable = [
        'order_number', 'user_id', 'status', 'payment_status', 'subtotal', 'discount_total', 'shipping_cost',
        'loyalty_discount', 'gift_card_amount', 'total', 'coupon_code', 'loyalty_points_redeemed',
        'loyalty_points_earned', 'shipping_method_id', 'shipping_method_name', 'shipping_eta', 'tracking_code',
        'shipping_note', 'address_snapshot', 'customer_note', 'admin_note', 'is_test_transaction', 'paid_at',
        'shipped_at', 'delivered_at', 'cancelled_at',
    ];

    protected function casts(): array
    {
        return [
            'address_snapshot' => 'array', 'is_test_transaction' => 'boolean', 'paid_at' => 'datetime',
            'shipped_at' => 'datetime', 'delivered_at' => 'datetime', 'cancelled_at' => 'datetime',
            'subtotal' => 'integer', 'discount_total' => 'integer', 'shipping_cost' => 'integer',
            'loyalty_discount' => 'integer', 'gift_card_amount' => 'integer', 'total' => 'integer',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function items()
    {
        return $this->hasMany(OrderItem::class);
    }

    public function events()
    {
        return $this->hasMany(OrderEvent::class)->orderBy('created_at')->orderBy('id');
    }

    public function paymentAttempts()
    {
        return $this->hasMany(PaymentAttempt::class);
    }

    public function shippingMethod()
    {
        return $this->belongsTo(ShippingMethod::class);
    }

    public function reservations()
    {
        return $this->hasMany(StockReservation::class);
    }

    public function returnRequests()
    {
        return $this->hasMany(ReturnRequest::class);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function canTransitionTo(string $status): bool
    {
        return in_array($status, self::TRANSITIONS[$this->status] ?? [], true);
    }

    public function isPaid(): bool
    {
        return in_array($this->payment_status, ['paid', 'paid_test'], true);
    }

    public function isTest(): bool
    {
        return (bool) $this->is_test_transaction;
    }

    public static function generateNumber(): string
    {
        do {
            $number = 'EG'.date('ymd').random_int(100000, 999999);
        } while (self::where('order_number', $number)->exists());

        return $number;
    }
}
