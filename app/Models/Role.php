<?php

namespace App\Models;

use App\Enums\RoleEnum;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Override;

class Role extends Model
{
    use HasFactory;

    public $timestamps = false;

    protected $fillable = ['name'];

    #[Override]
    public function casts(): array
    {
        return ['name' => RoleEnum::class];
    }

    public function user(): HasMany
    {
        return $this->hasMany(User::class);
    }
}
