<?php

namespace App\Models;

use App\Enums\StatusTicketTypeEnum;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Override;

class TicketType extends Model
{
    use HasFactory;

    protected $fillable = [
        'event_id',
        'name',
        'price',
        'quota',
        'reserved',
        'sold',
        'max_per_order',
        'status',
    ];

    #[Override]
    public function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'status' => StatusTicketTypeEnum::class,
        ];
    }

    public function getAvailableAttribute(): int
    {
        return $this->quota - $this->reserved - $this->sold;
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class, 'event_id');
    }

    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    public function stockRejections(): HasMany
    {
        return $this->hasMany(StockRejection::class);
    }
}
