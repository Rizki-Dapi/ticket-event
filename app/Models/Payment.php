<?php

namespace App\Models;

use App\Enums\StatusPaymentEnum;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Payment extends Model
{
    use HasFactory;

    protected $fillable = [
        'order_id',
        'provider',
        'provider_ref',
        'provider_payment_id',
        'amount',
        'currency',
        'status',
        'payment_url',
        'expires_at',
        'paid_at',
    ];

    protected $attributes = [
        'provider' => 'stripe',
        'status' => StatusPaymentEnum::PENDING->value,
    ];

    public function casts(): array
    {
        return [
            'status' => StatusPaymentEnum::class,
            'expires_at' => 'datetime',
            'paid_at' => 'datetime',
            'amount' => 'decimal:2',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id');
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class);
    }
}
