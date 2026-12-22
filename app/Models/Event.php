<?php

namespace App\Models;

use App\Enums\StatusEventEnum;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Event extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'category_id',
        'created_by',
        'title',
        'slug',
        'description',
        'venue_name',
        'city',
        'address',
        'starts_at',
        'sales_start_at',
        'sales_end_at',
        'status',
    ];

    protected $attributes = ['status' => StatusEventEnum::DRAFT->value];

    public function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'sales_start_at' => 'datetime',
            'sales_end_at' => 'datetime',
            'status' => StatusEventEnum::class,
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    public function ticketTypes(): HasMany
    {
        return $this->hasMany(TicketType::class);
    }

    public function inOnSale(): bool
    {
        return $this->status === StatusEventEnum::PUBLISHED
            && (! $this->sales_start_at || $this->sales_start_at->isPast())
            && (! $this->sales_end_at || $this->sales_end_at->isFuture());
    }
}
