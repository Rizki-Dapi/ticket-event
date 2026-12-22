<?php

namespace App\Models;

use App\Enums\StatusPaymentEnum;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Override;

class Refund extends Model
{
    use HasFactory;

    protected $fillable = [
        'payment_id',
        'provider',
        'provider_refund_id',
        'idempotency_key',
        'amount',
        'status',
        'reason',
        'refunded_at',
    ];

    protected $attributes = [
        'status' => StatusPaymentEnum::PENDING->value,
        'provider' => 'stripe',
    ];

    #[Override]
    public function casts(): array
    {
        return [
            'status' => StatusPaymentEnum::class,
            'amount' => 'decimal:2',
            'refunded_at' => 'datetime',
        ];
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class, 'payment_id');
    }

    public function tickets(): BelongsToMany
    {
        return $this->belongsToMany(Ticket::class, 'refund_tickets')
            ->withPivot('amount')
            ->withTimestamps();
    }

    public function refundTickets(): HasMany
    {
        return $this->hasMany(RefundTicket::class);
    }
}
