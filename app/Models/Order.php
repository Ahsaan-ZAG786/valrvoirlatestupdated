<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    protected $fillable = [
        'number',
        'customer_id',
        'email',
        'status',
        'payment_status',
        'fulfilment',
        'subtotal_pence',
        'discount_pence',
        'delivery_pence',
        'tax_pence',
        'total_pence',
        'discount_code',
        'shipping_address',
        'billing_address',
        'tracking_number',
        'carrier',
        'internal_note',
        'idempotency_key',
        'payment_token',
        'paid_at',
        'fulfilled_at',
        'cancelled_at',
    ];

    protected function casts(): array
    {
        return [
            'shipping_address' => 'array',
            'billing_address' => 'array',
            'paid_at' => 'datetime',
            'fulfilled_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(OrderEvent::class)->orderByDesc('created_at')->orderByDesc('id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderBy('created_at');
    }

    public function ref(): string
    {
        return '#' . (1000 + $this->number);
    }

    public function refDigits(): string
    {
        return (string) (1000 + $this->number);
    }
}
